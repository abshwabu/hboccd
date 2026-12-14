<?php

namespace App\Modules\Warehouse\DTOs;

final readonly class StockAllocationLine
{
    public function __construct(
        public int $branchId,
        public int $productId,
        public int $batchId,
        public int $locationId,
        public int $qtyUnits,
        public string $expiryDate,
        public int $debitLedgerId,
        public int $creditLedgerId,
    ) {}
}
