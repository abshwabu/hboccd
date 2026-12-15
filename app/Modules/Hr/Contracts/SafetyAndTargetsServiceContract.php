<?php

namespace App\Modules\Hr\Contracts;

use Carbon\CarbonInterface;

interface SafetyAndTargetsServiceContract
{
    /**
     * Check twice-a-year fire drill compliance for a branch.
     *
     * @return array{drills_this_year: int, due: bool, next_due_date: ?string}
     */
    public function fireDrillStatus(int $branchId, ?CarbonInterface $asOf = null): array;

    /**
     * Calculate salesman monthly incentive using Module 11 signed/settled trip quantities.
     *
     * @return array{target_cases: int, actual_cases: int, target_met: bool, incentive_etb: string}
     */
    public function calculateSalesmanIncentive(int $branchId, int $employeeId, string $period): array;
}
