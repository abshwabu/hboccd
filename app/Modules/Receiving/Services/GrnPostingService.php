<?php

namespace App\Modules\Receiving\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Contracts\GrnPostingServiceContract;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Receiving\Events\GoodsReceiptPosted;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\GoodsReceiptLine;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Qty;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class GrnPostingService implements GrnPostingServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
        private readonly ChecklistServiceContract $checklists,
        private readonly SignoffServiceContract $signoffs,
        private readonly StockServiceContract $stock,
        private readonly PurchaseOrderServiceContract $purchaseOrders,
    ) {}

    public function post(GoodsReceipt $grn, User $poster): GoodsReceipt
    {
        // Hard SoD rule: Finance cannot post a GRN
        if ($this->userHasFinanceRole($poster, $grn->branch_id)) {
            throw new AuthorizationException('Finance/Accountant cannot post a Goods Receipt Note.');
        }

        if (! $this->access->can($poster, 'receiving.goods_receipts.post', $grn->branch_id)) {
            throw new AuthorizationException('You do not have permission to post Goods Receipt Notes.');
        }

        if (! in_array($grn->status, [GoodsReceipt::STATUS_COMPARED, GoodsReceipt::STATUS_SIGNED], true)) {
            throw new DomainException("GRN must be compared and signed before posting (current status: {$grn->status}).");
        }

        $grn->loadMissing(['gateLog', 'lines']);

        // 1. Both mandatory checklists must be complete
        $this->checklists->assertComplete(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $grn->gateLog);
        $this->checklists->assertComplete(ChecklistTemplate::CODE_PRE_GRN_SIGN, $grn);

        // 2. All required sign-offs must be complete
        $this->signoffs->assertAllSignoffsComplete($grn);

        // 3. SoD Rule 2/3 chain check
        $chainKey = $grn->po_id !== null ? "po:{$grn->po_id}" : "grn:{$grn->id}";

        return DB::transaction(function () use ($grn, $poster, $chainKey): GoodsReceipt {
            $this->sod->assertAndRecord($poster, SodActions::GRN_POST, $chainKey, $grn);

            $receivingLocationId = $this->resolveZoneLocationId($grn->branch_id, ['receiving', 'main']);
            $quarantineLocationId = $this->resolveZoneLocationId($grn->branch_id, ['quarantine']);

            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $docRef = StockDocumentRef::fromModel($grn, $grn->grn_no, $poster, 'GRN stock receipt', $now);

            $acceptedCasesByProduct = [];
            $eventLines = [];
            $totalAcceptedValue = BigDecimal::of('0.00');

            foreach ($grn->lines as $line) {
                $unitsPerCase = (int) (DB::table('products')->where('id', $line->product_id)->value('units_per_case') ?? 24);
                $unitsPerCase = max(1, $unitsPerCase);

                $batchId = $this->findOrCreateBatch($line, $grn);
                $targetLocationId = $line->location_id ?? $receivingLocationId;

                // Receive accepted cases as AVAILABLE
                if ($line->accepted_qty > 0) {
                    $this->stock->receive(
                        productId: $line->product_id,
                        batchId: $batchId,
                        locationId: $targetLocationId,
                        qty: Qty::fromCases($line->accepted_qty, $unitsPerCase),
                        status: StockStatus::AVAILABLE,
                        document: $docRef,
                    );

                    $acceptedCasesByProduct[$line->product_id] = ($acceptedCasesByProduct[$line->product_id] ?? 0) + $line->accepted_qty;
                }

                // Receive held / quarantined / damaged cases into QUARANTINE zone as QUARANTINE
                $quarantinedCases = $this->quarantinedCasesForLine($line);
                if ($quarantinedCases > 0) {
                    $this->stock->receive(
                        productId: $line->product_id,
                        batchId: $batchId,
                        locationId: $quarantineLocationId,
                        qty: Qty::fromCases($quarantinedCases, $unitsPerCase),
                        status: StockStatus::QUARANTINE,
                        document: $docRef,
                    );
                }

                $unitPrice = $this->lookupUnitPrice($grn->po_id, $line->product_id);
                $lineAcceptedValue = Rounding::money($unitPrice->multipliedBy($line->accepted_qty));
                $totalAcceptedValue = $totalAcceptedValue->plus($lineAcceptedValue);

                $eventLines[] = [
                    'product_id' => $line->product_id,
                    'batch_id' => $batchId,
                    'accepted_cases' => $line->accepted_qty,
                    'quarantined_cases' => $quarantinedCases,
                    'unit_price' => (string) Rounding::unitPrice($unitPrice),
                    'accepted_value' => (string) $lineAcceptedValue,
                ];
            }

            // Transition via PostableDocument::post() for immutability + audit + DocumentPosted
            $grn->post($poster);

            // Update PO receiving progress (partly_received / received)
            if ($grn->po_id !== null && $acceptedCasesByProduct !== []) {
                $this->purchaseOrders->recordReceivingProgress($grn->po_id, $acceptedCasesByProduct);
            }

            GoodsReceiptPosted::dispatch(
                $grn->branch_id,
                $poster->id,
                $grn->id,
                $grn->grn_no,
                $grn->po_id,
                $grn->supplier_id,
                $eventLines,
                (string) Rounding::money($totalAcceptedValue),
            );

            return $grn->refresh()->load('lines');
        });
    }

    private function quarantinedCasesForLine(GoodsReceiptLine $line): int
    {
        $counted = (int) ($line->counted_qty ?? 0);

        if ($line->decision === GoodsReceiptLine::DECISION_QUARANTINE) {
            return $counted;
        }

        if ($line->decision === GoodsReceiptLine::DECISION_ACCEPT && $line->damaged_qty > 0) {
            return $line->damaged_qty;
        }

        // Rejected goods are sent back on the truck and do not enter warehouse stock
        return 0;
    }

    private function findOrCreateBatch(GoodsReceiptLine $line, GoodsReceipt $grn): int
    {
        $batchCode = $line->batch_code !== null && trim($line->batch_code) !== ''
            ? trim($line->batch_code)
            : null;

        if ($batchCode === null && is_string($grn->gateLog?->load_number) && trim($grn->gateLog->load_number) !== '') {
            $batchCode = trim($grn->gateLog->load_number);
        }

        if ($batchCode === null && $grn->po_id !== null) {
            $poLoad = DB::table('purchase_orders')->where('id', $grn->po_id)->value('load_number');
            if (is_string($poLoad) && trim($poLoad) !== '') {
                $batchCode = trim($poLoad);
            }
        }

        $batchCode ??= sprintf('%s-L%d', $grn->grn_no, $line->id);

        $existingId = DB::table('batches')
            ->where('product_id', $line->product_id)
            ->where('batch_code', $batchCode)
            ->value('id');

        if (is_numeric($existingId)) {
            return (int) $existingId;
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $prodDate = $line->production_date?->toDateString() ?? $grn->received_at->toDateString();
        $expiryDate = $line->expiry_date?->toDateString()
            ?? $grn->received_at->addDays(180)->toDateString();

        return (int) DB::table('batches')->insertGetId([
            'product_id' => $line->product_id,
            'batch_code' => $batchCode,
            'production_date' => $prodDate,
            'expiry_date' => $expiryDate,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param  list<string>  $zoneTypes
     */
    private function resolveZoneLocationId(int $branchId, array $zoneTypes): int
    {
        foreach ($zoneTypes as $zoneType) {
            $locationId = DB::table('locations')
                ->join('zones', 'zones.id', '=', 'locations.zone_id')
                ->where('locations.branch_id', $branchId)
                ->where('zones.type', $zoneType)
                ->where('locations.status', 'active')
                ->whereNull('locations.archived_at')
                ->orderBy('locations.pick_priority')
                ->value('locations.id');

            if (is_numeric($locationId)) {
                return (int) $locationId;
            }
        }

        throw new DomainException('No active location found for zone types ['.implode(', ', $zoneTypes)."] in branch #{$branchId}.");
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

    private function userHasFinanceRole(User $user, int $branchId): bool
    {
        $financeRoleId = DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
        if (! is_numeric($financeRoleId)) {
            return false;
        }

        return DB::table('role_assignments')
            ->where('user_id', $user->id)
            ->where('role_id', (int) $financeRoleId)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->exists();
    }
}
