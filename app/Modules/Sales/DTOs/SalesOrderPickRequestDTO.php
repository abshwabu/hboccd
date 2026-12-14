<?php

namespace App\Modules\Sales\DTOs;

final readonly class SalesOrderPickRequestDTO
{
    /**
     * @param  list<array{product_id: int, batch_id: int, location_id: int, qty_units: int, drop_sequence?: int}>  $allocations
     */
    public function __construct(
        public int $branchId,
        public int $salesOrderId,
        public string $orderNo,
        public ?string $truckRouteRef,
        public array $allocations,
    ) {}
}
