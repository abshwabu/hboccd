<?php

namespace App\Modules\Hr\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PayrollPosted implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array<string, string>  $totals
     */
    public function __construct(
        public readonly int $branchId,
        public readonly int $payrollRunId,
        public readonly string $runNo,
        public readonly string $period,
        public readonly string $payDate,
        public readonly array $totals,
        public readonly int $postedBy,
    ) {}
}
