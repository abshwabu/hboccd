<?php

namespace App\Modules\Sales\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class SaleReleased implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $branchId,
        public readonly int $salesOrderId,
        public readonly string $orderNo,
        public readonly int $invoiceId,
        public readonly int $gatePassId,
        public readonly string $passNo,
        public readonly ?int $customerId,
        public readonly int $releasedBy,
    ) {}
}
