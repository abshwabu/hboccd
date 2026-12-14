<?php

namespace App\Modules\Warehouse\DTOs;

final readonly class StockReservation
{
    /**
     * @param  list<StockAllocationLine>  $lines
     */
    public function __construct(
        public int $branchId,
        public int $productId,
        public StockDocumentRef $document,
        public array $lines,
    ) {}

    public function totalUnits(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            $total += $line->qtyUnits;
        }

        return $total;
    }
}
