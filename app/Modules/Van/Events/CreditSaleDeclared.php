<?php

namespace App\Modules\Van\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class CreditSaleDeclared implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $branchId,
        public readonly int $tripId,
        public readonly int $declarationId,
        public readonly int $customerId,
        public readonly string $goodsValue,
        public readonly string $depositValue,
        public readonly string $emptiesCreditValue,
        public readonly string $netAmount,
        public readonly ?int $salesInvoiceId,
        public readonly int $recordedBy,
    ) {}
}
