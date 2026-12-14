<?php

namespace App\Modules\Receiving\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Receiving\Contracts\OperatorLicenceCheck;
use App\Modules\Receiving\Contracts\PutawaySuggesterContract;
use App\Modules\Receiving\DTOs\PutawaySuggestionDTO;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\PutawayTask;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PutawaySuggester implements PutawaySuggesterContract
{
    public function __construct(
        private readonly StockServiceContract $stock,
        private readonly OperatorLicenceCheck $licenceCheck,
        private readonly AccessServiceContract $access,
    ) {}

    public function suggestForGrn(GoodsReceipt $grn): array
    {
        $grn->loadMissing('lines');

        $branchId = $grn->branch_id;
        $receivingLocationId = $this->resolveReceivingLocationId($branchId);

        // Candidate storage locations in main / sub_main zones
        $candidates = DB::table('locations')
            ->join('zones', 'zones.id', '=', 'locations.zone_id')
            ->where('locations.branch_id', $branchId)
            ->whereIn('zones.type', ['main', 'sub_main'])
            ->where('locations.status', 'active')
            ->whereNull('locations.archived_at')
            ->orderBy('locations.pick_priority')
            ->get([
                'locations.id',
                'locations.code',
                'locations.pick_priority',
                'locations.capacity_units',
                'locations.shareable_rule',
                'zones.type as zone_type',
            ]);

        if ($candidates->isEmpty()) {
            throw new DomainException("No active main/sub_main putaway locations found for branch #{$branchId}.");
        }

        // Occupied units per location and (location, product, batch) occupancy
        $balances = DB::table('stock_balances')
            ->where('branch_id', $branchId)
            ->where('quantity_units', '>', 0)
            ->get(['location_id', 'product_id', 'batch_id', 'quantity_units']);

        $occupiedByLocation = [];
        $skusByLocation = [];
        $batchesByLocation = [];
        foreach ($balances as $b) {
            $locId = (int) $b->location_id;
            $occupiedByLocation[$locId] = ($occupiedByLocation[$locId] ?? 0) + (int) $b->quantity_units;
            $skusByLocation[$locId][(int) $b->product_id] = true;
            $batchesByLocation[$locId][(int) $b->product_id.':'.(int) $b->batch_id] = true;
        }

        // 30-day issue velocity per SKU (net negative stock_ledger per document)
        $since = CarbonImmutable::now('Africa/Addis_Ababa')->subDays(30);
        $velocityRows = DB::table('stock_ledger')
            ->where('branch_id', $branchId)
            ->where('posted_at', '>=', $since)
            ->groupBy('product_id', 'document_type', 'document_id')
            ->havingRaw('SUM(qty_delta_units) < 0')
            ->selectRaw('product_id, ABS(SUM(qty_delta_units)) as issued_units')
            ->get();

        $velocityByProduct = [];
        foreach ($velocityRows as $row) {
            $pId = (int) $row->product_id;
            $velocityByProduct[$pId] = ($velocityByProduct[$pId] ?? 0) + (int) $row->issued_units;
        }

        $suggestions = [];
        $plannedAddedByLocation = [];

        foreach ($grn->lines as $line) {
            if ($line->accepted_qty <= 0) {
                continue;
            }

            $product = DB::table('products')->where('id', $line->product_id)->first(['id', 'code', 'name', 'units_per_case']);
            if ($product === null) {
                continue;
            }

            $unitsPerCase = max(1, (int) $product->units_per_case);
            $qtyUnits = $line->accepted_qty * $unitsPerCase;
            $batchCode = $line->batch_code !== null && trim($line->batch_code) !== ''
                ? trim($line->batch_code)
                : sprintf('%s-L%d', $grn->grn_no, $line->id);

            $batch = DB::table('batches')
                ->where('product_id', $line->product_id)
                ->where('batch_code', $batchCode)
                ->first(['id', 'batch_code', 'expiry_date']);

            if ($batch === null) {
                continue;
            }

            $batchId = (int) $batch->id;
            $fromLocId = $line->location_id ?? $receivingLocationId;
            $skuVelocity = $velocityByProduct[$line->product_id] ?? 0;
            $isFastMover = $skuVelocity >= (20 * $unitsPerCase);

            // Check if this batch is older (earlier expiry) than existing batches of the same SKU
            $latestExistingExpiry = DB::table('batches')
                ->where('product_id', $line->product_id)
                ->where('id', '!=', $batchId)
                ->max('expiry_date');
            $isOlderBatch = $latestExistingExpiry !== null && (string) $batch->expiry_date < (string) $latestExistingExpiry;

            $bestCandidate = null;
            $bestScore = PHP_INT_MIN;
            $bestReason = '';

            foreach ($candidates as $loc) {
                $locId = (int) $loc->id;
                $occupied = ($occupiedByLocation[$locId] ?? 0) + ($plannedAddedByLocation[$locId] ?? 0);
                $capacity = $loc->capacity_units !== null ? (int) $loc->capacity_units : null;

                // Capacity check
                if ($capacity !== null && ($capacity - $occupied) < $qtyUnits) {
                    continue;
                }

                // Shareable rule check
                $rule = is_string($loc->shareable_rule) ? json_decode($loc->shareable_rule, true) : null;
                $allowMixedSku = is_array($rule) ? (bool) ($rule['allow_mixed_sku'] ?? true) : true;
                $allowMixedBatch = is_array($rule) ? (bool) ($rule['allow_mixed_batch'] ?? true) : true;

                $existingSkus = array_keys($skusByLocation[$locId] ?? []);
                $hasDifferentSku = $existingSkus !== [] && ! in_array($line->product_id, $existingSkus, true);
                if ($hasDifferentSku && ! $allowMixedSku) {
                    continue;
                }

                $sameBatchPresent = isset($batchesByLocation[$locId][$line->product_id.':'.$batchId]);
                $sameSkuOtherBatch = in_array($line->product_id, $existingSkus, true) && ! $sameBatchPresent;
                if ($sameSkuOtherBatch && ! $allowMixedBatch) {
                    continue;
                }

                $score = 0;
                $reasons = [];

                // 1. Same SKU + same batch kept together
                if ($sameBatchPresent) {
                    $score += 1000;
                    $reasons[] = 'same SKU & batch consolidated';
                }

                // 2. Main zone preferred over sub_main
                if ($loc->zone_type === 'main') {
                    $score += 100;
                }

                // 3. Accessibility (lower pick_priority = closer to dispatch bay)
                $priorityWeight = 1;
                if ($isFastMover) {
                    $priorityWeight += 3;
                    $reasons[] = 'fast-mover near dispatch bay';
                }
                if ($isOlderBatch) {
                    $priorityWeight += 2;
                    $reasons[] = 'older batch in most accessible slot';
                }
                $score -= ((int) $loc->pick_priority) * $priorityWeight * 10;

                if ($reasons === []) {
                    $reasons[] = 'available capacity in main storage';
                }

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestCandidate = $loc;
                    $bestReason = implode('; ', $reasons);
                }
            }

            if ($bestCandidate === null) {
                // Full-truckload fallback: pick active main/sub_main bay with highest free capacity
                $fallback = $candidates->sortByDesc(static function (object $loc) use ($occupiedByLocation, $plannedAddedByLocation): int {
                    $locId = (int) $loc->id;
                    $occupied = ($occupiedByLocation[$locId] ?? 0) + ($plannedAddedByLocation[$locId] ?? 0);
                    $capacity = $loc->capacity_units !== null ? (int) $loc->capacity_units : PHP_INT_MAX;

                    return $capacity - $occupied;
                })->first();

                if ($fallback === null) {
                    throw new DomainException("No putaway location available for SKU {$product->code} ({$qtyUnits} units).");
                }

                $bestCandidate = $fallback;
                $bestReason = 'largest free-capacity bay (multi-bay split recommended)';
            }

            $suggestedLocId = (int) $bestCandidate->id;
            $suggestedLocCode = (string) $bestCandidate->code;
            $plannedAddedByLocation[$suggestedLocId] = ($plannedAddedByLocation[$suggestedLocId] ?? 0) + $qtyUnits;
            $skusByLocation[$suggestedLocId][$line->product_id] = true;
            $batchesByLocation[$suggestedLocId][$line->product_id.':'.$batchId] = true;

            $palletLabel = $this->buildPalletLabel(
                grnNo: $grn->grn_no,
                sku: (string) $product->code,
                productName: (string) $product->name,
                batchCode: (string) $batch->batch_code,
                receiptDate: $grn->received_at->toDateString(),
                bestBefore: (string) $batch->expiry_date,
                qtyCases: $line->accepted_qty,
                locationCode: $suggestedLocCode,
            );

            $suggestions[] = new PutawaySuggestionDTO(
                goodsReceiptLineId: $line->id,
                productId: $line->product_id,
                productCode: (string) $product->code,
                batchId: $batchId,
                batchCode: (string) $batch->batch_code,
                qtyCases: $line->accepted_qty,
                qtyUnits: $qtyUnits,
                fromLocationId: $fromLocId,
                suggestedLocationId: $suggestedLocId,
                suggestedLocationCode: $suggestedLocCode,
                reason: $bestReason,
                palletLabelData: $palletLabel,
            );
        }

        return $suggestions;
    }

    public function createTasksForGrn(GoodsReceipt $grn, User $user): array
    {
        if ($grn->status !== GoodsReceipt::STATUS_POSTED) {
            throw new DomainException('Putaway tasks can only be created after the GRN is posted.');
        }

        $suggestions = $this->suggestForGrn($grn);
        $tasks = [];

        foreach ($suggestions as $suggestion) {
            /** @var PutawayTask $task */
            $task = PutawayTask::withoutGlobalScopes()->firstOrCreate(
                ['goods_receipt_line_id' => $suggestion->goodsReceiptLineId],
                [
                    'branch_id' => $grn->branch_id,
                    'goods_receipt_id' => $grn->id,
                    'product_id' => $suggestion->productId,
                    'batch_id' => $suggestion->batchId,
                    'from_location_id' => $suggestion->fromLocationId,
                    'suggested_location_id' => $suggestion->suggestedLocationId,
                    'qty_cases' => $suggestion->qtyCases,
                    'qty_units' => $suggestion->qtyUnits,
                    'status' => PutawayTask::STATUS_PENDING,
                    'pallet_label_data' => $suggestion->palletLabelData,
                ],
            );

            $tasks[] = $task;
        }

        return $tasks;
    }

    public function confirmPutaway(
        PutawayTask $task,
        int $targetLocationId,
        ?string $overrideReason,
        User $storekeeper,
        ?User $forkliftOperator = null,
    ): PutawayTask {
        if (! $this->access->can($storekeeper, 'receiving.goods_receipts.create', $task->branch_id)
            && ! $this->access->can($storekeeper, 'receiving.goods_receipts.edit', $task->branch_id)
            && ! $this->access->can($storekeeper, 'warehouse.transfers.create', $task->branch_id)) {
            throw new AuthorizationException('You do not have permission to confirm putaway tasks.');
        }

        if ($task->status === PutawayTask::STATUS_COMPLETED) {
            throw new DomainException("Putaway task #{$task->id} is already completed.");
        }

        // Forklift licence check via Module 14 contract (permissive default until Module 14 binds real check)
        if ($forkliftOperator !== null) {
            $this->licenceCheck->assertLicensed($forkliftOperator, 'forklift');
        }

        $trimmedReason = $overrideReason !== null ? trim($overrideReason) : null;
        if ($targetLocationId !== $task->suggested_location_id && ($trimmedReason === null || $trimmedReason === '')) {
            throw new InvalidArgumentException('Changing the suggested putaway location requires an override reason.');
        }

        $targetCode = (string) (DB::table('locations')->where('id', $targetLocationId)->value('code') ?? '');
        if ($targetCode === '') {
            throw new InvalidArgumentException("Target putaway location #{$targetLocationId} not found.");
        }

        return DB::transaction(function () use ($task, $targetLocationId, $targetCode, $trimmedReason, $storekeeper, $forkliftOperator): PutawayTask {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            if ($targetLocationId !== $task->from_location_id) {
                $docRef = StockDocumentRef::fromModel(
                    $task,
                    "PUT-{$task->id}",
                    $storekeeper,
                    $trimmedReason ?? 'Putaway confirmation',
                    $now,
                );

                $this->stock->transfer(
                    productId: $task->product_id,
                    batchId: $task->batch_id,
                    fromLocationId: $task->from_location_id,
                    toLocationId: $targetLocationId,
                    qty: $task->qty_units,
                    document: $docRef,
                    status: StockStatus::AVAILABLE,
                );
            }

            $label = $task->pallet_label_data;
            $label['location_code'] = $targetCode;

            $task->forceFill([
                'confirmed_location_id' => $targetLocationId,
                'override_reason' => $targetLocationId !== $task->suggested_location_id ? $trimmedReason : null,
                'status' => PutawayTask::STATUS_COMPLETED,
                'operator_id' => $forkliftOperator?->id,
                'confirmed_by' => $storekeeper->id,
                'confirmed_at' => $now,
                'pallet_label_data' => $label,
            ])->save();

            return $task->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPalletLabel(
        string $grnNo,
        string $sku,
        string $productName,
        string $batchCode,
        string $receiptDate,
        string $bestBefore,
        int $qtyCases,
        string $locationCode,
    ): array {
        $qrPayload = json_encode([
            'sku' => $sku,
            'batch' => $batchCode,
            'receipt_date' => $receiptDate,
            'best_before' => $bestBefore,
            'qty_cases' => $qtyCases,
            'grn' => $grnNo,
        ], JSON_THROW_ON_ERROR);

        return [
            'grn_no' => $grnNo,
            'sku' => $sku,
            'product_name' => $productName,
            'batch_code' => $batchCode,
            'receipt_date' => $receiptDate,
            'best_before' => $bestBefore,
            'qty_cases' => $qtyCases,
            'location_code' => $locationCode,
            'qr_payload' => $qrPayload,
        ];
    }

    private function resolveReceivingLocationId(int $branchId): int
    {
        foreach (['receiving', 'main'] as $zoneType) {
            $id = DB::table('locations')
                ->join('zones', 'zones.id', '=', 'locations.zone_id')
                ->where('locations.branch_id', $branchId)
                ->where('zones.type', $zoneType)
                ->where('locations.status', 'active')
                ->whereNull('locations.archived_at')
                ->orderBy('locations.pick_priority')
                ->value('locations.id');

            if (is_numeric($id)) {
                return (int) $id;
            }
        }

        throw new DomainException("No active receiving location found for branch #{$branchId}.");
    }
}
