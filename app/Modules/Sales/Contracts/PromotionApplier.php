<?php

namespace App\Modules\Sales\Contracts;

use App\Modules\Sales\Models\SalesOrder;

/**
 * Promotion application contract (Module 12 provides full implementation; Module 09 ships a no-op default).
 */
interface PromotionApplier
{
    /**
     * Evaluate and apply active promotions to a sales order.
     *
     * @return list<array{promotion_id: int, name: string, discount_etb: string}>
     */
    public function apply(SalesOrder $order): array;

    /**
     * List active promotions visible during customer check.
     *
     * @return list<array{id: int, name: string, description: string}>
     */
    public function activePromotionsFor(int $branchId, ?int $customerId): array;
}
