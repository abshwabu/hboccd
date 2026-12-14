<?php

namespace App\Modules\Receiving\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AttachmentServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Empties\Contracts\BottlerEmptiesRecorder;
use App\Modules\Empties\DTOs\BottlerEmptiesMovementDTO;
use App\Modules\Purchasing\Contracts\ClaimServiceContract;
use App\Modules\Receiving\Contracts\GoodsReceiptServiceContract;
use App\Modules\Receiving\Exceptions\BlindCountNotCompletedException;
use App\Modules\Receiving\Models\GateLog;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\GoodsReceiptLine;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GoodsReceiptService implements GoodsReceiptServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
        private readonly SettingsContract $settings,
        private readonly AttachmentServiceContract $attachments,
        private readonly BottlerEmptiesRecorder $emptiesRecorder,
        private readonly ClaimServiceContract $claims,
        private readonly SeparationOfDutiesContract $sod,
    ) {}

    public function createDraft(array $data, User $storekeeper): GoodsReceipt
    {
        $branchId = $data['branch_id'];

        if (! $this->access->can($storekeeper, 'receiving.goods_receipts.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to create Goods Receipt Notes.');
        }

        $clientUuid = isset($data['client_uuid']) && trim((string) $data['client_uuid']) !== ''
            ? trim((string) $data['client_uuid'])
            : null;

        if ($clientUuid !== null) {
            /** @var GoodsReceipt|null $existing */
            $existing = GoodsReceipt::withoutGlobalScopes()->where('client_uuid', $clientUuid)->first();
            if ($existing !== null) {
                return $existing->load('lines');
            }
        }

        /** @var GateLog|null $gateLog */
        $gateLog = GateLog::withoutGlobalScopes()->find($data['gate_log_id']);
        if ($gateLog === null || $gateLog->branch_id !== $branchId) {
            throw new InvalidArgumentException('Gate log not found for this branch.');
        }

        if (! in_array($gateLog->status, [GateLog::STATUS_ADMITTED, GateLog::STATUS_OFFLOADING], true)) {
            throw new DomainException("Truck must be admitted or offloading before creating a GRN (gate status: {$gateLog->status}).");
        }

        $isUnordered = (bool) ($data['is_unordered'] ?? false);
        $poId = $data['po_id'] ?? null;
        $deviationId = $data['deviation_id'] ?? null;

        if ($isUnordered) {
            if ($poId !== null) {
                throw new DomainException('Unordered receipt cannot be linked to a purchase order (po_id must be null).');
            }

            $this->assertGmApprovedUnorderedDeviation($branchId, $deviationId);
        } elseif ($poId === null) {
            throw new DomainException('A purchase order is required unless this is an approved unordered receipt.');
        } else {
            // SoD Rule 2: the user who prepared the PO cannot create its GRN
            $this->sod->assert($storekeeper, SodActions::GRN_CREATE, "po:{$poId}");
        }

        $supplierId = $data['supplier_id'] ?? null;
        if ($supplierId === null && $poId !== null) {
            $poSupplier = DB::table('purchase_orders')->where('id', $poId)->value('supplier_id');
            $supplierId = is_numeric($poSupplier) ? (int) $poSupplier : null;
        }
        if ($supplierId === null) {
            $defaultSupplier = DB::table('suppliers')->where('code', 'EABSC')->value('id');
            $supplierId = is_numeric($defaultSupplier) ? (int) $defaultSupplier : null;
        }

        $receivedAt = isset($data['received_at']) && trim((string) $data['received_at']) !== ''
            ? CarbonImmutable::parse((string) $data['received_at'], 'Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use (
            $branchId,
            $poId,
            $gateLog,
            $supplierId,
            $receivedAt,
            $storekeeper,
            $isUnordered,
            $deviationId,
            $clientUuid,
            $data,
        ): GoodsReceipt {
            $grnNo = $this->numbers->next('goods_receipt', $branchId);

            /** @var GoodsReceipt $grn */
            $grn = GoodsReceipt::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'grn_no' => $grnNo,
                'po_id' => $poId,
                'gate_log_id' => $gateLog->id,
                'supplier_id' => $supplierId,
                'received_at' => $receivedAt,
                'status' => GoodsReceipt::STATUS_DRAFT,
                'storekeeper_id' => $storekeeper->id,
                'is_unordered' => $isUnordered,
                'deviation_id' => $deviationId,
                'client_uuid' => $clientUuid,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            if ($poId !== null) {
                $this->sod->assertAndRecord($storekeeper, SodActions::GRN_CREATE, "po:{$poId}", $grn);
            }

            if ($poId !== null) {
                $poLines = DB::table('purchase_order_lines')
                    ->where('purchase_order_id', $poId)
                    ->get();

                $dnQuantities = $data['delivery_note_quantities'] ?? [];

                foreach ($poLines as $poLine) {
                    $productId = (int) $poLine->product_id;
                    $orderedQty = (int) ($poLine->confirmed_cases ?? $poLine->qty_cases);
                    $dnQty = array_key_exists($productId, $dnQuantities)
                        ? max(0, (int) $dnQuantities[$productId])
                        : $orderedQty;

                    GoodsReceiptLine::query()->create([
                        'goods_receipt_id' => $grn->id,
                        'product_id' => $productId,
                        'ordered_qty' => $orderedQty,
                        'delivery_note_qty' => $dnQty,
                        'counted_qty' => null,
                        'damaged_qty' => 0,
                        'accepted_qty' => 0,
                        'decision' => GoodsReceiptLine::DECISION_ACCEPT,
                    ]);
                }
            } else {
                foreach ($data['lines'] ?? [] as $lineInput) {
                    GoodsReceiptLine::query()->create([
                        'goods_receipt_id' => $grn->id,
                        'product_id' => (int) $lineInput['product_id'],
                        'ordered_qty' => 0,
                        'delivery_note_qty' => max(0, (int) ($lineInput['delivery_note_qty'] ?? 0)),
                        'counted_qty' => null,
                        'damaged_qty' => 0,
                        'accepted_qty' => 0,
                        'decision' => GoodsReceiptLine::DECISION_ACCEPT,
                    ]);
                }
            }

            return $grn->load('lines');
        });
    }

    public function blindCountView(GoodsReceipt $grn): array
    {
        $grn->loadMissing('lines');

        $productIds = $grn->lines->pluck('product_id')->unique()->values()->all();
        $products = DB::table('products')
            ->whereIn('id', $productIds)
            ->get(['id', 'code', 'name', 'min_remaining_shelf_life_days'])
            ->keyBy('id');

        $lineIds = $grn->lines->pluck('id')->all();
        $photoCounts = DB::table('attachments')
            ->where('attachable_type', GoodsReceiptLine::class)
            ->whereIn('attachable_id', $lineIds)
            ->selectRaw('attachable_id, COUNT(*) as cnt')
            ->groupBy('attachable_id')
            ->pluck('cnt', 'attachable_id');

        return [
            'id' => $grn->id,
            'grn_no' => $grn->grn_no,
            'status' => $grn->status,
            'gate_log_id' => $grn->gate_log_id,
            'received_at' => $grn->received_at->toIso8601String(),
            'is_unordered' => $grn->is_unordered,
            'empties_received' => $grn->empties_received ?? [],
            'empties_returned' => $grn->empties_returned ?? [],
            'empties_balance' => $grn->empties_balance,
            'lines' => $grn->lines->map(static function (GoodsReceiptLine $line) use ($products, $photoCounts): array {
                $product = $products->get($line->product_id);

                // Strictly NEVER include ordered_qty or delivery_note_qty in blind-count view!
                return [
                    'id' => $line->id,
                    'product_id' => $line->product_id,
                    'product_code' => $product !== null ? (string) $product->code : null,
                    'product_name' => $product !== null ? (string) $product->name : null,
                    'min_remaining_shelf_life_days' => $product !== null ? (int) $product->min_remaining_shelf_life_days : 0,
                    'counted_qty' => $line->counted_qty,
                    'damaged_qty' => $line->damaged_qty,
                    'accepted_qty' => $line->accepted_qty,
                    'production_date' => $line->production_date?->toDateString(),
                    'expiry_date' => $line->expiry_date?->toDateString(),
                    'batch_code' => $line->batch_code,
                    'location_id' => $line->location_id,
                    'quality_issue' => $line->quality_issue,
                    'decision' => $line->decision,
                    'shelf_life_flagged' => $line->shelf_life_flagged,
                    'remaining_shelf_life_days' => $line->remaining_shelf_life_days,
                    'photo_count' => (int) ($photoCounts[$line->id] ?? 0),
                    'notes' => $line->notes,
                ];
            })->values()->all(),
        ];
    }

    public function attachLinePhoto(GoodsReceiptLine $line, UploadedFile $file, User $user): int
    {
        /** @var GoodsReceipt $grn */
        $grn = $line->goodsReceipt()->withoutGlobalScopes()->firstOrFail();

        if (! $this->access->can($user, 'receiving.goods_receipts.create', $grn->branch_id)
            && ! $this->access->can($user, 'receiving.goods_receipts.edit', $grn->branch_id)) {
            throw new AuthorizationException('You do not have permission to attach GRN photos.');
        }

        $attachment = $this->attachments->store(
            file: $file,
            attachableType: $line->getMorphClass(),
            attachableId: $line->id,
            branchId: $grn->branch_id,
            uploader: $user,
        );

        return (int) $attachment->getKey();
    }

    public function recordBlindCount(
        GoodsReceipt $grn,
        array $lines,
        array $emptiesReceived,
        array $emptiesReturned,
        User $storekeeper,
    ): GoodsReceipt {
        if (! $this->access->can($storekeeper, 'receiving.goods_receipts.create', $grn->branch_id)
            && ! $this->access->can($storekeeper, 'receiving.goods_receipts.edit', $grn->branch_id)) {
            throw new AuthorizationException('You do not have permission to record GRN counts.');
        }

        if (! in_array($grn->status, [GoodsReceipt::STATUS_DRAFT, GoodsReceipt::STATUS_COUNTED], true)) {
            throw new DomainException("Cannot modify blind count when GRN is in status [{$grn->status}].");
        }

        if ($lines === []) {
            throw new InvalidArgumentException('At least one counted line is required.');
        }

        return DB::transaction(function () use ($grn, $lines, $emptiesReceived, $emptiesReturned, $storekeeper): GoodsReceipt {
            $grn->load('lines');
            $receivedDate = $grn->received_at->startOfDay();

            foreach ($lines as $input) {
                $productId = (int) $input['product_id'];
                $countedQty = max(0, (int) $input['counted_qty']);
                $damagedQty = max(0, (int) ($input['damaged_qty'] ?? 0));

                if ($damagedQty > $countedQty) {
                    throw new InvalidArgumentException('Damaged quantity cannot exceed counted quantity.');
                }

                $qualityIssue = isset($input['quality_issue']) && trim((string) $input['quality_issue']) !== ''
                    ? trim((string) $input['quality_issue'])
                    : null;

                if ($qualityIssue !== null && ! in_array($qualityIssue, GoodsReceiptLine::QUALITY_ISSUES, true)) {
                    throw new InvalidArgumentException("Invalid quality issue [{$qualityIssue}].");
                }

                $requestedDecision = isset($input['decision']) && trim((string) $input['decision']) !== ''
                    ? trim((string) $input['decision'])
                    : GoodsReceiptLine::DECISION_ACCEPT;

                if (! in_array($requestedDecision, GoodsReceiptLine::DECISIONS, true)) {
                    throw new InvalidArgumentException("Invalid line decision [{$requestedDecision}].");
                }

                $lineClientUuid = isset($input['client_uuid']) && trim((string) $input['client_uuid']) !== ''
                    ? trim((string) $input['client_uuid'])
                    : null;

                /** @var GoodsReceiptLine|null $line */
                $line = null;
                if ($lineClientUuid !== null) {
                    $line = $grn->lines->firstWhere('client_uuid', $lineClientUuid);
                    if ($line !== null && $line->counted_qty !== null) {
                        // Idempotent replay for this GRN line UUID — preserve existing saved count
                        continue;
                    }
                }

                if ($line === null) {
                    $line = isset($input['line_id'])
                        ? $grn->lines->firstWhere('id', (int) $input['line_id'])
                        : $grn->lines->firstWhere('product_id', $productId);
                }

                if ($line === null) {
                    $line = GoodsReceiptLine::query()->create([
                        'goods_receipt_id' => $grn->id,
                        'product_id' => $productId,
                        'ordered_qty' => 0,
                        'delivery_note_qty' => 0,
                    ]);
                }

                // Shelf-life validation against products.min_remaining_shelf_life_days
                $expiryDate = isset($input['expiry_date']) && trim((string) $input['expiry_date']) !== ''
                    ? CarbonImmutable::parse((string) $input['expiry_date'], 'Africa/Addis_Ababa')->startOfDay()
                    : null;

                $minShelfLifeDays = (int) (DB::table('products')->where('id', $productId)->value('min_remaining_shelf_life_days') ?? 0);
                $remainingDays = $expiryDate !== null ? (int) $receivedDate->diffInDays($expiryDate, false) : null;
                $shelfLifeFlagged = $remainingDays !== null && $minShelfLifeDays > 0 && $remainingDays < $minShelfLifeDays;

                $decision = $requestedDecision;
                if ($shelfLifeFlagged && $decision === GoodsReceiptLine::DECISION_ACCEPT) {
                    // Default to quarantine when below SKU minimum shelf life
                    $decision = GoodsReceiptLine::DECISION_QUARANTINE;
                }

                // REC-05: Photos are mandatory for any decision other than accept
                if ($decision !== GoodsReceiptLine::DECISION_ACCEPT) {
                    $photoCount = DB::table('attachments')
                        ->where('attachable_type', $line->getMorphClass())
                        ->where('attachable_id', $line->id)
                        ->count();

                    if ($photoCount < 1) {
                        throw new DomainException(
                            "Photos are mandatory for any decision other than accept (REC-05): line #{$line->id} has decision [{$decision}] with 0 photo attachments."
                        );
                    }
                }

                $acceptedQty = GoodsReceiptLine::computeAcceptedQty($countedQty, $damagedQty, $decision);

                $line->forceFill([
                    'counted_qty' => $countedQty,
                    'damaged_qty' => $damagedQty,
                    'accepted_qty' => $acceptedQty,
                    'production_date' => isset($input['production_date']) && trim((string) $input['production_date']) !== ''
                        ? CarbonImmutable::parse((string) $input['production_date'], 'Africa/Addis_Ababa')->toDateString()
                        : null,
                    'expiry_date' => $expiryDate?->toDateString(),
                    'batch_code' => isset($input['batch_code']) && trim((string) $input['batch_code']) !== ''
                        ? trim((string) $input['batch_code'])
                        : null,
                    'location_id' => $input['location_id'] ?? $line->location_id,
                    'quality_issue' => $qualityIssue,
                    'decision' => $decision,
                    'shelf_life_flagged' => $shelfLifeFlagged,
                    'remaining_shelf_life_days' => $remainingDays,
                    'notes' => isset($input['notes']) && trim((string) $input['notes']) !== '' ? trim((string) $input['notes']) : null,
                    'client_uuid' => $lineClientUuid ?? $line->client_uuid,
                ])->save();
            }

            // Record returnables via Module 08 contract BottlerEmptiesRecorder
            $normReceived = $this->normalizeEmpties($emptiesReceived);
            $normReturned = $this->normalizeEmpties($emptiesReturned);
            $balance = $this->emptiesRecorder->record(
                new BottlerEmptiesMovementDTO(
                    branchId: $grn->branch_id,
                    grnId: $grn->id,
                    grnNo: $grn->grn_no,
                    supplierId: $grn->supplier_id,
                    movementDate: $grn->received_at->toDateString(),
                    emptiesReceived: $normReceived,
                    emptiesReturned: $normReturned,
                ),
                $storekeeper,
            );

            $grn->forceFill([
                'status' => GoodsReceipt::STATUS_COUNTED,
                'counted_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                'empties_received' => $normReceived,
                'empties_returned' => $normReturned,
                'empties_balance' => $balance->toArray(),
            ])->save();

            return $grn->refresh()->load('lines');
        });
    }

    public function compare(GoodsReceipt $grn, User $user): array
    {
        if (! $this->access->can($user, 'receiving.goods_receipts.view', $grn->branch_id)) {
            throw new AuthorizationException('You do not have permission to view GRN comparison.');
        }

        $grn->load('lines');

        // Server-side blind count enforcement: 409 Conflict until counted_qty is saved!
        $hasUncountedLine = $grn->lines->contains(static fn (GoodsReceiptLine $line): bool => $line->counted_qty === null);
        if ($grn->status === GoodsReceipt::STATUS_DRAFT || $hasUncountedLine) {
            throw new BlindCountNotCompletedException;
        }

        $toleranceRaw = $this->settings->get('tolerance_receiving', $grn->branch_id);
        $tolerance = is_numeric($toleranceRaw) ? BigDecimal::of((string) $toleranceRaw) : BigDecimal::of('0');

        $totalVarianceCases = 0;
        $claimsCreated = [];
        $comparisonLines = [];

        $shouldCreateClaims = $grn->status === GoodsReceipt::STATUS_COUNTED;

        DB::transaction(function () use (
            $grn,
            $user,
            $tolerance,
            $shouldCreateClaims,
            &$totalVarianceCases,
            &$claimsCreated,
            &$comparisonLines,
        ): void {
            foreach ($grn->lines as $line) {
                $counted = (int) $line->counted_qty;
                $ordered = $line->ordered_qty;
                $deliveryNote = $line->delivery_note_qty;
                $accepted = $line->accepted_qty;
                $damagedOrRejected = max(0, $counted - $accepted);
                $shortageVsDn = max(0, $deliveryNote - $counted);
                $varianceVsDn = $counted - $deliveryNote;

                $lineDiscrepancyCases = abs($varianceVsDn) + $damagedOrRejected;
                $totalVarianceCases += $lineDiscrepancyCases;

                if ($shouldCreateClaims && $grn->supplier_id !== null) {
                    $unitPrice = $this->lookupUnitPrice($grn->po_id, $line->product_id);
                    $batches = $line->batch_code !== null ? [$line->batch_code] : [];

                    // 1. Shortage claim if counted < delivery_note_qty
                    if ($shortageVsDn > 0) {
                        $amount = (string) Rounding::money($unitPrice->multipliedBy($shortageVsDn));
                        $claim = $this->claims->createFromDiscrepancy(
                            branchId: $grn->branch_id,
                            supplierId: $grn->supplier_id,
                            claimType: 'shortage',
                            amount: $amount,
                            deliveryDate: $grn->received_at->toDateString(),
                            grnId: $grn->id,
                            poId: $grn->po_id,
                            supplierInvoiceId: null,
                            productId: $line->product_id,
                            qtyCases: $shortageVsDn,
                            batchCodes: $batches,
                            user: $user,
                            notes: "Auto-claim from {$grn->grn_no}: counted {$counted} vs delivery note {$deliveryNote}.",
                        );
                        $claimsCreated[] = $claim->claim_no;
                    }

                    // 2. Damage / quality / expiry claim if damaged_qty > 0 or rejected/quarantined
                    if ($damagedOrRejected > 0) {
                        $claimType = $line->shelf_life_flagged
                            ? 'expiry'
                            : ($line->quality_issue !== null && $line->quality_issue !== 'broken' ? 'quality' : 'damage');
                        $amount = (string) Rounding::money($unitPrice->multipliedBy($damagedOrRejected));
                        $claim = $this->claims->createFromDiscrepancy(
                            branchId: $grn->branch_id,
                            supplierId: $grn->supplier_id,
                            claimType: $claimType,
                            amount: $amount,
                            deliveryDate: $grn->received_at->toDateString(),
                            grnId: $grn->id,
                            poId: $grn->po_id,
                            supplierInvoiceId: null,
                            productId: $line->product_id,
                            qtyCases: $damagedOrRejected,
                            batchCodes: $batches,
                            user: $user,
                            notes: "Auto-claim from {$grn->grn_no}: {$damagedOrRejected} cases ({$line->decision}, issue: ".($line->quality_issue ?? 'n/a').').',
                        );
                        $claimsCreated[] = $claim->claim_no;
                    }
                }

                $comparisonLines[] = [
                    'line_id' => $line->id,
                    'product_id' => $line->product_id,
                    'ordered_qty' => $ordered,
                    'delivery_note_qty' => $deliveryNote,
                    'received_qty' => $counted,
                    'accepted_qty' => $accepted,
                    'damaged_or_rejected_qty' => $damagedOrRejected,
                    'variance_vs_delivery_note' => $varianceVsDn,
                    'decision' => $line->decision,
                    'quality_issue' => $line->quality_issue,
                    'shelf_life_flagged' => $line->shelf_life_flagged,
                ];
            }

            $requiresSupervisor = BigDecimal::of($totalVarianceCases)->isGreaterThan($tolerance);

            if ($grn->status === GoodsReceipt::STATUS_COUNTED) {
                $grn->forceFill([
                    'status' => GoodsReceipt::STATUS_COMPARED,
                    'compared_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                    'requires_supervisor_signoff' => $requiresSupervisor,
                ])->save();
            }
        });

        $grn->refresh();

        return [
            'grn_id' => $grn->id,
            'grn_no' => $grn->grn_no,
            'status' => $grn->status,
            'total_variance_cases' => $totalVarianceCases,
            'tolerance_receiving' => (string) $tolerance,
            'requires_supervisor_signoff' => $grn->requires_supervisor_signoff,
            'claims_created' => $claimsCreated,
            'empties_balance' => $grn->empties_balance,
            'lines' => $comparisonLines,
        ];
    }

    private function assertGmApprovedUnorderedDeviation(int $branchId, ?int $deviationId): void
    {
        if ($deviationId === null) {
            throw new DomainException('Unordered receipt requires an approved General Manager Deviation Log entry.');
        }

        $deviation = DB::table('deviation_logs')
            ->where('id', $deviationId)
            ->where('branch_id', $branchId)
            ->where('process', 'unordered_receipt')
            ->whereNotNull('approved_by')
            ->whereNotNull('approved_at')
            ->first();

        if ($deviation === null) {
            throw new AuthorizationException('Unordered receipt deviation must be approved before creating an unordered GRN.');
        }

        $gmRoleId = DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
        if (! is_numeric($gmRoleId)) {
            throw new AuthorizationException('Owner/General Manager role not configured.');
        }

        $isGm = DB::table('role_assignments')
            ->where('user_id', (int) $deviation->approved_by)
            ->where('role_id', (int) $gmRoleId)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->exists();

        if (! $isGm) {
            throw new AuthorizationException('Unordered receipt deviation must be approved by the Owner/General Manager.');
        }
    }

    /**
     * @param  list<array{type: string, product_id?: int|null, qty: int}>  $items
     * @return list<array{type: string, product_id: int|null, qty: int}>
     */
    private function normalizeEmpties(array $items): array
    {
        $allowed = ['empty_cases', 'bottles', 'crates', 'pallets'];
        $result = [];

        foreach ($items as $item) {
            $type = $item['type'];
            if (! in_array($type, $allowed, true)) {
                throw new InvalidArgumentException("Invalid returnable type [{$type}]. Allowed: empty_cases, bottles, crates, pallets.");
            }

            $result[] = [
                'type' => $type,
                'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                'qty' => max(0, $item['qty']),
            ];
        }

        return $result;
    }

    private function lookupUnitPrice(?int $poId, int $productId): BigDecimal
    {
        if ($poId !== null) {
            $price = DB::table('purchase_order_lines')
                ->where('purchase_order_id', $poId)
                ->where('product_id', $productId)
                ->value('unit_price');

            if (is_numeric($price)) {
                return BigDecimal::of((string) $price);
            }
        }

        return BigDecimal::of('0.00');
    }
}
