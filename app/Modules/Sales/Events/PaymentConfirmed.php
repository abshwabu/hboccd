<?php

namespace App\Modules\Sales\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class PaymentConfirmed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $branchId,
        public readonly int $paymentId,
        public readonly string $paymentNo,
        public readonly ?int $invoiceId,
        public readonly string $method,
        public readonly string $amount,
        public readonly int $confirmedBy,
    ) {}
}
