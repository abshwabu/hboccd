<?php

namespace App\Modules\Catalog\DTOs;

use Brick\Math\BigDecimal;

final readonly class SupplierInvoiceLineResult
{
    public function __construct(
        public int $productId,
        public string $productCode,
        public string $exciseClassCode,
        public int $qtyCases,
        public BigDecimal $unitPrice,
        public BigDecimal $recomputedLineTotal,
        public BigDecimal $lineTotal,
        public BigDecimal $lineTotalDifference,
        public BigDecimal $exciseRatePct,
        public BigDecimal $exciseAmount,
        public BigDecimal $serviceChargePerCase,
        public BigDecimal $serviceChargeAmount,
    ) {}
}
