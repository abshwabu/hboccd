<?php

namespace App\Modules\Catalog\DTOs;

use Brick\Math\BigDecimal;

final readonly class SupplierInvoiceResult
{
    /**
     * @param  list<SupplierInvoiceLineResult>  $lines
     * @param  array<string, BigDecimal>  $differences
     */
    public function __construct(
        public array $lines,
        public BigDecimal $a,
        public BigDecimal $b,
        public BigDecimal $c,
        public BigDecimal $d,
        public BigDecimal $e,
        public BigDecimal $f,
        public BigDecimal $g,
        public BigDecimal $h,
        public BigDecimal $payable,
        public array $differences = [],
    ) {}
}
