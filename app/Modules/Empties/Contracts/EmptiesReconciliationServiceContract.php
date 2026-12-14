<?php

namespace App\Modules\Empties\Contracts;

use App\Models\User;
use App\Modules\Empties\Models\EmptiesReconciliationRun;
use Carbon\CarbonInterface;

interface EmptiesReconciliationServiceContract
{
    /**
     * Execute a weekly empties reconciliation for a branch over [periodStart, periodEnd].
     * Computes opening balance, bought (posted GRN full-goods cases * returnables per case),
     * delivered to customers, collected from customers and vans, returned to bottler,
     * expected vs actual closing balance, and variance %.
     * If abs(variance_pct) > empties_variance_pct (default 1%), opens a Module 07 Investigation
     * assigned to the Operations Manager.
     */
    public function runForBranch(
        int $branchId,
        CarbonInterface|string $periodStart,
        CarbonInterface|string $periodEnd,
        ?User $actor = null,
    ): EmptiesReconciliationRun;

    /**
     * Run weekly empties reconciliation across all active branches for the previous week.
     *
     * @return list<EmptiesReconciliationRun>
     */
    public function runWeeklyForAllBranches(?CarbonInterface $asOf = null): array;
}
