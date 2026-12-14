<?php

namespace App\Modules\Warehouse\DTOs;

final readonly class FefoAllocationLine
{
    public function __construct(
        public int $branchId,
        public int $productId,
        public int $batchId,
        public string $batchCode,
        public int $locationId,
        public string $locationCode,
        public int $qtyUnits,
        public string $expiryDate,
        public ?string $firstReceivedAt,
        public int $pickPriority,
    ) {}
}
