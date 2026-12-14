<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Contracts\ReplenishmentPromotionProvider;
use Carbon\CarbonInterface;

/**
 * Default promotion demand provider returning 0 extra units until Module 12 (Promotions) binds its implementation.
 */
class NoOpReplenishmentPromotionProvider implements ReplenishmentPromotionProvider
{
    public function extraUnits(int $productId, int $branchId, CarbonInterface $asOf): int
    {
        return 0;
    }
}
