<?php

namespace App\Modules\Purchasing\Contracts;

use Carbon\CarbonInterface;

/**
 * Extension hook for Module 12 (Promotions) to supply extra replenishment demand units
 * for active or upcoming promotions.
 */
interface ReplenishmentPromotionProvider
{
    public function extraUnits(int $productId, int $branchId, CarbonInterface $asOf): int;
}
