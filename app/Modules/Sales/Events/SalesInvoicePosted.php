<?php

namespace App\Modules\Sales\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class SalesInvoicePosted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $branchId,
        public readonly int $invoiceId,
        public readonly string $invoiceNo,
        public readonly ?int $customerId,
        public readonly string $goodsPreVat,
        public readonly string $vatTotal,
        public readonly string $depositTotal,
        public readonly string $emptiesCreditTotal,
        public readonly string $netDue,
        public readonly int $postedBy,
    ) {}
}
