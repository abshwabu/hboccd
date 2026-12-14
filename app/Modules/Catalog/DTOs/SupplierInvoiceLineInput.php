<?php

namespace App\Modules\Catalog\DTOs;

use App\Modules\Catalog\Models\Product;
use Brick\Math\BigDecimal;

final readonly class SupplierInvoiceLineInput
{
    public function __construct(
        public Product|int $product,
        public int $qtyCases,
        public BigDecimal|int|string|null $unitPrice = null,
        public BigDecimal|int|string|null $bottlerLineTotal = null,
        public BigDecimal|int|string|null $serviceChargePerCase = null,
    ) {}
}
