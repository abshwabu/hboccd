<?php

namespace App\Modules\Van\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class TripSettled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $branchId,
        public readonly int $tripId,
        public readonly string $tripNo,
        public readonly int $settlementId,
        public readonly string $settlementNo,
        public readonly int $salesmanId,
        public readonly string $salesValue,
        public readonly string $depositOnSold,
        public readonly string $emptiesCredit,
        public readonly string $declaredCreditNet,
        public readonly string $expectedCash,
        public readonly string $countedCash,
        public readonly string $cashVariance,
        public readonly string $countedBank,
        public readonly string $bankVariance,
        public readonly int $postedBy,
    ) {}
}
