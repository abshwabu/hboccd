<?php

namespace App\Modules\Van\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Consumed by Module 14 (HR) to process salesman shortage recovery deductions.
 */
class ShortageRecoveryRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $branchId,
        public readonly int $shortageRecoveryId,
        public readonly int $tripId,
        public readonly int $tripSettlementId,
        public readonly int $salesmanId,
        public readonly string $amount,
        public readonly string $varianceType,
        public readonly string $policy,
    ) {}
}
