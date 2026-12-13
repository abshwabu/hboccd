<?php

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\Models\Product;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Extension hook for promotional discounts (implemented in Module 12; defaults to NoOpPromotionApplier).
 */
interface PromotionApplier
{
    /**
     * Return a non-negative per-case pre-VAT discount amount in ETB.
     */
    public function apply(
        Product $product,
        ?object $customer,
        int $qtyCases,
        string $channel,
        BigDecimal $pricePreVat,
        CarbonImmutable $date,
    ): BigDecimal;
}
