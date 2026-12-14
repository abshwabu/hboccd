<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\HousekeepingLog;
use Carbon\CarbonInterface;

interface HousekeepingServiceContract
{
    /**
     * Complete and sign the daily housekeeping checklist (cleanliness, temperature/ventilation, leaks, pests).
     *
     * @param  array<string, bool|array{checked?: bool, note?: string|null}>  $answers
     */
    public function completeAndSign(
        int $branchId,
        CarbonInterface|string $logDate,
        array $answers,
        User $supervisor,
        ?string $notes = null,
    ): HousekeepingLog;

    /**
     * Raise an alert if a branch is missing its signed daily housekeeping checklist for the given date.
     * Returns true if an alert was raised (checklist missing), false if already completed.
     */
    public function alertIfMissing(int $branchId, CarbonInterface|string|null $date = null): bool;
}
