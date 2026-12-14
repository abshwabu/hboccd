<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Contracts\PromotionApplier;
use App\Modules\Sales\Models\SalesOrder;

/**
 * Default no-op PromotionApplier (Module 12 overrides with real promotion rules).
 */
class NullPromotionApplier implements PromotionApplier
{
    public function apply(SalesOrder $order): array
    {
        return [];
    }

    public function activePromotionsFor(int $branchId, ?int $customerId): array
    {
        return [];
    }
}
