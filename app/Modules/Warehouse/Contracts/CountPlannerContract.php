<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\CountSession;
use Carbon\CarbonInterface;

interface CountPlannerContract
{
    /**
     * Plan a daily spot count of at least 10 fast-moving SKUs (ranked by 30-day ledger issues)
     * plus all high-value items (ranked by landed cost from price_components).
     */
    public function planDailySpotCount(
        int $branchId,
        CarbonInterface|string|null $plannedDate = null,
        ?User $creator = null,
    ): CountSession;

    /**
     * Plan a weekly section count of one warehouse zone on deterministic rotation.
     */
    public function planWeeklySectionCount(
        int $branchId,
        CarbonInterface|string|null $plannedDate = null,
        ?User $creator = null,
    ): CountSession;

    /**
     * Plan a monthly full count of finished goods and empties area.
     * Requires a witness holding Finance/Accountant or Quality and Safety Officer role.
     */
    public function planMonthlyFullCount(
        int $branchId,
        User $witness,
        CarbonInterface|string|null $plannedDate = null,
        ?User $creator = null,
    ): CountSession;

    /**
     * Manually create a cycle, surprise, or monthly_full count session.
     *
     * @param  list<int>  $productIds
     */
    public function createManualCount(
        int $branchId,
        string $type,
        CarbonInterface|string $plannedDate,
        ?int $zoneId,
        ?User $witness,
        array $productIds,
        User $creator,
        ?string $notes = null,
    ): CountSession;
}
