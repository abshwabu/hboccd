<?php

namespace App\Modules\Sales\Contracts;

use App\Modules\Sales\DTOs\CreditCheckResultDTO;
use Carbon\CarbonInterface;

interface CreditPolicyContract
{
    /**
     * Check whether a customer can take credit for the given amount.
     * Blocks walk-ins, pending/closed/blocked accounts, amounts exceeding credit limit,
     * and accounts with any invoice overdue by more than terms_days.
     */
    public function check(
        int $branchId,
        ?int $customerId,
        string $amount,
        ?CarbonInterface $asOf = null,
    ): CreditCheckResultDTO;
}
