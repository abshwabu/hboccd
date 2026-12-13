<?php

namespace App\Modules\Catalog\DTOs;

use Brick\Math\BigDecimal;

final readonly class ResolvedPriceDTO
{
    public function __construct(
        public int $productId,
        public int $priceListId,
        public string $priceListName,
        public string $tierUsed,
        public BigDecimal $pricePreVat,
        public BigDecimal $vatRatePct,
        public BigDecimal $vat,
        public BigDecimal $priceInclVat,
        public BigDecimal $landedCostExVat,
        public BigDecimal $landedCostInclVat,
        public BigDecimal $marginAmount,
        public BigDecimal $marginPct,
        public bool $isBelowCost,
        public BigDecimal $promotionDiscount,
    ) {}
}
