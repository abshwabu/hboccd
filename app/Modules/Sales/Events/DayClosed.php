<?php

namespace App\Modules\Sales\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class DayClosed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $branchId,
        public readonly int $dayClosingId,
        public readonly string $businessDate,
        public readonly string $expectedCash,
        public readonly string $countedCash,
        public readonly string $expectedBank,
        public readonly string $confirmedBank,
        public readonly int $cashierId,
        public readonly int $supervisorId,
    ) {}
}
