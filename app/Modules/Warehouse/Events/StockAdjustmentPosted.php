<?php

namespace App\Modules\Warehouse\Events;

use App\Modules\Warehouse\Models\AdjustmentRequest;
use App\Support\DomainEvent;

class StockAdjustmentPosted extends DomainEvent
{
    /**
     * @param  list<array{
     *     product_id: int,
     *     batch_id: int,
     *     location_id: int,
     *     qty_delta_units: int,
     *     line_value: string,
     * }>  $lines
     */
    public function __construct(
        int $branchId,
        int $userId,
        public readonly int $adjustmentRequestId,
        public readonly string $requestNo,
        public readonly string $reason,
        public readonly string $totalValue,
        public readonly array $lines,
    ) {
        parent::__construct(
            branch_id: $branchId,
            user_id: $userId,
            source_type: AdjustmentRequest::class,
            source_id: $adjustmentRequestId,
        );
    }
}
