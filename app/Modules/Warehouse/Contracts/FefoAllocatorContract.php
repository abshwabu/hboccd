<?php

namespace App\Modules\Warehouse\Contracts;

use App\Modules\Warehouse\DTOs\FefoAllocationLine;
use Carbon\CarbonInterface;

interface FefoAllocatorContract
{
    /**
     * Allocate available, non-expired, non-blocked stock in strict FEFO order:
     * earliest expiry -> oldest receipt -> lowest pick_priority.
     *
     * @param  array{
     *     as_of?: CarbonInterface|string|null,
     *     allow_partial?: bool,
     *     lock?: bool,
     *     min_remaining_shelf_life_days?: int|null,
     * }  $options
     * @return list<FefoAllocationLine>
     */
    public function allocate(int $productId, int $qtyUnits, int $branchId, array $options = []): array;
}
