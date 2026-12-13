<?php

namespace App\Modules\Catalog\DTOs;

use Brick\Math\BigDecimal;

final readonly class DepositItemDTO
{
    public function __construct(
        public int $returnableItemId,
        public string $code,
        public string $name,
        public string $type,
        public int $qtyPerCase,
        public BigDecimal $unitDeposit,
        public string $vatTreatment,
        public BigDecimal $netAmount,
        public BigDecimal $vatAmount,
        public BigDecimal $grossAmount,
    ) {}
}
