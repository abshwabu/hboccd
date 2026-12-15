<?php

namespace App\Modules\Hr\Services;

use App\Modules\Hr\Contracts\SafetyAndTargetsServiceContract;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SafetyAndTargetsService implements SafetyAndTargetsServiceContract
{
    public function fireDrillStatus(int $branchId, ?CarbonInterface $asOf = null): array
    {
        $now = $asOf !== null ? CarbonImmutable::instance($asOf) : CarbonImmutable::now('Africa/Addis_Ababa');
        $yearStart = $now->startOfYear()->toDateString();
        $yearEnd = $now->endOfYear()->toDateString();

        $drillsThisYear = DB::table('fire_drills')
            ->where('branch_id', $branchId)
            ->whereBetween('drill_date', [$yearStart, $yearEnd])
            ->count();

        $latest = DB::table('fire_drills')
            ->where('branch_id', $branchId)
            ->orderByDesc('drill_date')
            ->first(['next_due_date']);

        $nextDue = $latest !== null ? (string) $latest->next_due_date : null;
        $due = $drillsThisYear < 2 && ($nextDue === null || $now->toDateString() >= $nextDue);

        return [
            'drills_this_year' => $drillsThisYear,
            'due' => $due,
            'next_due_date' => $nextDue,
        ];
    }

    public function calculateSalesmanIncentive(int $branchId, int $employeeId, string $period): array
    {
        $target = DB::table('sales_targets')
            ->where('branch_id', $branchId)
            ->where('employee_id', $employeeId)
            ->where('period', $period)
            ->first(['target_cases', 'flat_bonus_on_target', 'bonus_per_extra_case']);

        if ($target === null) {
            return ['target_cases' => 0, 'actual_cases' => 0, 'target_met' => false, 'incentive_etb' => '0.00'];
        }

        $userId = DB::table('employees')->where('id', $employeeId)->value('user_id');
        if ($userId === null) {
            return ['target_cases' => (int) $target->target_cases, 'actual_cases' => 0, 'target_met' => false, 'incentive_etb' => '0.00'];
        }

        // Sum derived sold cases across Module 11 signed/settled trips in this YYYY-MM period
        $lines = DB::table('trip_load_lines')
            ->join('trips', 'trips.id', '=', 'trip_load_lines.trip_id')
            ->join('products', 'products.id', '=', 'trip_load_lines.product_id')
            ->where('trips.branch_id', $branchId)
            ->where('trips.salesman_id', (int) $userId)
            ->whereIn('trips.status', ['settled', 'signed'])
            ->where('trips.trip_date', 'like', "{$period}-%")
            ->get([
                'trip_load_lines.opening_units',
                'trip_load_lines.topup_units',
                'trip_load_lines.midday_return_units',
                'trip_load_lines.breakage_units',
                'trip_load_lines.counted_on_return_units',
                'products.units_per_case',
            ]);

        $actualCases = 0;
        foreach ($lines as $l) {
            $soldUnits = max(0, (int) $l->opening_units + (int) $l->topup_units - (int) $l->midday_return_units - (int) $l->breakage_units - (int) ($l->counted_on_return_units ?? 0));
            $upc = max(1, (int) $l->units_per_case);
            $actualCases += intdiv($soldUnits, $upc);
        }

        $targetCases = (int) $target->target_cases;
        $targetMet = $actualCases >= $targetCases;
        $incentive = BigDecimal::of('0.00');

        if ($targetMet) {
            $incentive = $incentive->plus(BigDecimal::of((string) $target->flat_bonus_on_target));
            $extra = max(0, $actualCases - $targetCases);
            if ($extra > 0) {
                $incentive = $incentive->plus(BigDecimal::of((string) $target->bonus_per_extra_case)->multipliedBy($extra));
            }
        }

        return [
            'target_cases' => $targetCases,
            'actual_cases' => $actualCases,
            'target_met' => $targetMet,
            'incentive_etb' => (string) Rounding::money($incentive),
        ];
    }
}
