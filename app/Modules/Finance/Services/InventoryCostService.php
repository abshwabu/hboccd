<?php

namespace App\Modules\Finance\Services;

use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Finance\Contracts\InventoryCostServiceContract;
use App\Modules\Finance\Models\InventoryCost;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DomainException;
use Illuminate\Support\Facades\DB;

class InventoryCostService implements InventoryCostServiceContract
{
    public function __construct(
        private readonly EmptiesServiceContract $empties,
    ) {}

    public function recordReceipt(
        int $branchId,
        int $productId,
        int $qtyUnits,
        string $totalLandedCostExVat,
    ): InventoryCost {
        if ($qtyUnits <= 0) {
            throw new DomainException('Receipt quantity must be positive.');
        }

        $addedCost = Rounding::money($totalLandedCostExVat);

        return DB::transaction(function () use ($branchId, $productId, $qtyUnits, $addedCost): InventoryCost {
            /** @var InventoryCost|null $row */
            $row = InventoryCost::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                $avg = $addedCost->dividedBy($qtyUnits, 4, RoundingMode::HalfUp);

                /** @var InventoryCost $created */
                $created = InventoryCost::withoutGlobalScopes()->create([
                    'branch_id' => $branchId,
                    'product_id' => $productId,
                    'qty_on_hand_units' => $qtyUnits,
                    'total_cost_etb' => (string) $addedCost,
                    'weighted_avg_unit_cost' => (string) $avg,
                ]);

                return $created;
            }

            $newQty = $row->qty_on_hand_units + $qtyUnits;
            $newTotal = Rounding::money(BigDecimal::of($row->total_cost_etb)->plus($addedCost));
            $newAvg = $newQty > 0
                ? $newTotal->dividedBy($newQty, 4, RoundingMode::HalfUp)
                : BigDecimal::of('0.0000');

            $row->forceFill([
                'qty_on_hand_units' => $newQty,
                'total_cost_etb' => (string) $newTotal,
                'weighted_avg_unit_cost' => (string) $newAvg,
            ])->save();

            return $row->refresh();
        });
    }

    public function recordIssue(int $branchId, int $productId, int $qtyUnits): array
    {
        if ($qtyUnits <= 0) {
            throw new DomainException('Issue quantity must be positive.');
        }

        return DB::transaction(function () use ($branchId, $productId, $qtyUnits): array {
            /** @var InventoryCost|null $row */
            $row = InventoryCost::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return ['unit_cost' => '0.0000', 'total_cost' => '0.00'];
            }

            $unitCost = BigDecimal::of($row->weighted_avg_unit_cost);
            $cogs = Rounding::money($unitCost->multipliedBy($qtyUnits));
            $newQty = max(0, $row->qty_on_hand_units - $qtyUnits);
            $newTotal = $newQty === 0
                ? BigDecimal::of('0.00')
                : Rounding::money(BigDecimal::of($row->total_cost_etb)->minus($cogs));
            if ($newTotal->isNegative()) {
                $newTotal = BigDecimal::of('0.00');
            }

            $row->forceFill([
                'qty_on_hand_units' => $newQty,
                'total_cost_etb' => (string) $newTotal,
            ])->save();

            return [
                'unit_cost' => (string) Rounding::unitPrice($unitCost),
                'total_cost' => (string) $cogs,
            ];
        });
    }

    public function averageUnitCost(int $branchId, int $productId): string
    {
        $val = InventoryCost::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->value('weighted_avg_unit_cost');

        return $val !== null ? (string) Rounding::unitPrice((string) $val) : '0.0000';
    }

    public function emptiesValuation(int $branchId): array
    {
        $lines = $this->empties->depotCountLines($branchId);
        $total = BigDecimal::of('0.00');
        $items = [];

        foreach ($lines as $line) {
            $qty = max(0, (int) $line['system_qty']);
            $dep = Rounding::money($line['deposit_etb']);
            $val = Rounding::money($dep->multipliedBy($qty));
            $total = $total->plus($val);

            $items[] = [
                'returnable_item_id' => $line['returnable_item_id'],
                'qty' => $qty,
                'deposit_etb' => (string) $dep,
                'value_etb' => (string) $val,
            ];
        }

        return [
            'total_etb' => (string) Rounding::money($total),
            'items' => $items,
        ];
    }
}
