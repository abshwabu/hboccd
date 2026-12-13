<?php

namespace App\Modules\Catalog\DTOs;

use Brick\Math\BigDecimal;

final readonly class DepositBreakdownDTO
{
    /**
     * @param  list<DepositItemDTO>  $items
     */
    public function __construct(
        public array $items,
        public BigDecimal $netTotal,
        public BigDecimal $vatTotal,
        public BigDecimal $grossTotal,
    ) {}
}
