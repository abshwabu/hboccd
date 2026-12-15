<?php

namespace App\Modules\Fleet\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WorkOrderCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $branchId,
        public readonly int $workOrderId,
        public readonly string $woNo,
        public readonly int $vehicleId,
        public readonly string $labourCost,
        public readonly string $partsCost,
        public readonly string $totalCost,
        public readonly string $completedAt,
    ) {}
}
