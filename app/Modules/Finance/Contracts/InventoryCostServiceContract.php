<?php

namespace App\Modules\Finance\Contracts;

use App\Modules\Finance\Models\InventoryCost;

interface InventoryCostServiceContract
{
    /**
     * Update weighted-average cost on goods receipt (landed cost incl. excise & service charge, excl. recoverable VAT).
     */
    public function recordReceipt(
        int $branchId,
        int $productId,
        int $qtyUnits,
        string $totalLandedCostExVat,
    ): InventoryCost;

    /**
     * Issue stock at current weighted-average cost and return exact COGS.
     *
     * @return array{unit_cost: string, total_cost: string}
     */
    public function recordIssue(
        int $branchId,
        int $productId,
        int $qtyUnits,
    ): array;

    public function averageUnitCost(int $branchId, int $productId): string;

    /**
     * Value depot empties separately at the current deposit in force.
     *
     * @return array{total_etb: string, items: list<array{returnable_item_id: int, qty: int, deposit_etb: string, value_etb: string}>}
     */
    public function emptiesValuation(int $branchId): array;
}
