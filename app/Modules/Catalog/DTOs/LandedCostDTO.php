<?php

namespace App\Modules\Catalog\DTOs;

use Brick\Math\BigDecimal;

final readonly class LandedCostDTO
{
    public function __construct(
        public int $productId,
        public string $date,
        public BigDecimal $bottlerPrice,
        public BigDecimal $exciseRatePct,
        public BigDecimal $excise,
        public BigDecimal $serviceCharge,
        public BigDecimal $costExVat,
        public BigDecimal $vatRatePct,
        public BigDecimal $vat,
        public BigDecimal $shelfPriceInclVat,
    ) {}
}
