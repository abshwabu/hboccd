<?php

namespace App\Modules\Finance\Contracts;

use App\Models\User;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\Journal;
use Carbon\CarbonInterface;

interface JournalServiceContract
{
    /**
     * Post a balanced, append-only double-entry journal.
     * Enforces: debits == credits > 0, active postable accounts, and open fiscal period.
     *
     * @param  list<array{
     *     account_id?: int|null,
     *     account_code?: string|null,
     *     cost_centre_id?: int|null,
     *     debit?: string|null,
     *     credit?: string|null,
     *     party_type?: string|null,
     *     party_id?: int|null,
     *     memo?: string|null,
     * }>  $lines
     */
    public function post(
        int $branchId,
        CarbonInterface|string $date,
        array $lines,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $memo = null,
        ?User $actor = null,
    ): Journal;

    /**
     * Reverse a posted journal by creating an equal-and-opposite reversing journal.
     */
    public function reverse(
        Journal $journal,
        User $actor,
        string $reason,
        CarbonInterface|string|null $reversalDate = null,
    ): Journal;

    public function closePeriod(FiscalPeriod $period, User $actor): FiscalPeriod;

    public function lockPeriod(FiscalPeriod $period, User $actor): FiscalPeriod;

    public function accountIdByCode(string $code): int;
}
