<?php

namespace App\Modules\Sales\Contracts;

use App\Models\User;
use App\Modules\Sales\Models\DayClosing;
use Carbon\CarbonInterface;

interface DayClosingServiceContract
{
    /**
     * 12. Perform depot day closing: computes expected vs counted cash/bank & variance,
     * attaches mandatory day_closing checklist run, lists uncollected orders & voids,
     * and enforces SoD Rule 7 (supervisor co-signs; cashier cannot close alone).
     *
     * @param  array<string, bool>  $checklistAnswers
     */
    public function closeDay(
        int $branchId,
        CarbonInterface|string $businessDate,
        string $countedCash,
        string $confirmedBank,
        array $checklistAnswers,
        User $cashier,
        User $supervisor,
        ?string $notes = null,
    ): DayClosing;
}
