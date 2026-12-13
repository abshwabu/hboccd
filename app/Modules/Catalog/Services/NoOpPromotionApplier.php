<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\PromotionApplier;
use App\Modules\Catalog\Models\Product;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Default no-op promotion applier until Module 12 registers promotional rules.
 */
final class NoOpPromotionApplier implements PromotionApplier
{
    public function apply(
        Product $product,
        ?object $customer,
        int $qtyCases,
        string $channel,
        BigDecimal $pricePreVat,
        CarbonImmutable $date,
    ): BigDecimal {
        return BigDecimal::of('0.00');
    }
}
