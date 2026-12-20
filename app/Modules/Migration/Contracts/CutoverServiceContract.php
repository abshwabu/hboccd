<?php

namespace App\Modules\Migration\Contracts;

use App\Models\User;
use App\Modules\Migration\Models\CutoverSignoff;
use App\Modules\Migration\Models\DowntimeEntry;
use App\Modules\Migration\Models\ParallelRunReconciliation;
use Carbon\CarbonInterface;

interface CutoverServiceContract
{
    public function freeze(int $branchId, string $cutoverDate, ?User $actor = null): CutoverSignoff;

    public function isFrozen(int $branchId): bool;

    /**
     * Record a sign-off for one of the 4 required roles ('gm'|'finance'|'warehouse'|'sales'),
     * enforcing 4-way SoD (four distinct users).
     */
    public function signOff(CutoverSignoff $signoff, string $role, User $signer): CutoverSignoff;

    /**
     * Unfreeze and open a branch for live operations after all 4 distinct sign-offs are recorded.
     */
    public function open(CutoverSignoff $signoff, ?User $actor = null): CutoverSignoff;

    /**
     * Record a paper/downtime manual document entry preserving original number, date, and 24h SLA flag.
     */
    public function recordDowntimeEntry(
        int $branchId,
        string $documentType,
        string $originalNumber,
        string $originalDate,
        string $reason,
        User $actor,
        ?CarbonInterface $enteredAt = null,
    ): DowntimeEntry;

    /**
     * Compare supervisor's paper totals against system totals (stock, cash, empties) for a parallel-run day.
     */
    public function recordParallelRunComparison(
        int $branchId,
        string $runDate,
        int $paperStockCases,
        string $paperCashEtb,
        int $paperEmptiesCases,
        User $supervisor,
        ?string $notes = null,
    ): ParallelRunReconciliation;
}
