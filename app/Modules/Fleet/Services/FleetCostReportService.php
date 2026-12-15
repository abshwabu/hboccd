<?php

namespace App\Modules\Fleet\Services;

use App\Modules\Fleet\Contracts\FleetCostReportContract;
use App\Modules\Fleet\Models\Vehicle;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class FleetCostReportService implements FleetCostReportContract
{
    public function monthlySummary(int $branchId, string $period): array
    {
        $vehicles = Vehicle::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->orderBy('plate')
            ->get();

        $vehicleRows = [];
        $vanCost = BigDecimal::of('0.00');
        $vanCases = 0;
        $delCost = BigDecimal::of('0.00');
        $delCases = 0;

        foreach ($vehicles as $v) {
            $fuelLitres = Rounding::money((string) (DB::table('fuel_logs')
                ->where('branch_id', $branchId)
                ->where('vehicle_id', $v->id)
                ->where('date', 'like', "{$period}-%")
                ->sum('litres') ?: '0'));

            $fuelCost = Rounding::money((string) (DB::table('fuel_logs')
                ->where('branch_id', $branchId)
                ->where('vehicle_id', $v->id)
                ->where('date', 'like', "{$period}-%")
                ->sum('total') ?: '0'));

            $mntCost = Rounding::money((string) (DB::table('work_orders')
                ->where('branch_id', $branchId)
                ->where('vehicle_id', $v->id)
                ->where('status', 'done')
                ->where('completed_at', 'like', "{$period}-%")
                ->sum('total_cost') ?: '0'));

            $driverCost = BigDecimal::of('0.00');
            if ($v->assigned_driver_id !== null) {
                $sal = DB::table('employees')->where('id', $v->assigned_driver_id)->value('base_salary');
                if ($sal !== null) {
                    $driverCost = Rounding::money((string) $sal);
                }
            }

            $trips = DB::table('trips')
                ->where('branch_id', $branchId)
                ->where('vehicle_id', $v->id)
                ->where('trip_date', 'like', "{$period}-%")
                ->get(['id', 'trip_type', 'distance_km']);

            $tripsCount = $trips->count();
            $distanceKm = (int) $trips->sum('distance_km');
            $tripIds = $trips->pluck('id')->all();

            $casesDelivered = 0;
            if ($tripIds !== []) {
                $lines = DB::table('trip_load_lines')
                    ->join('products', 'products.id', '=', 'trip_load_lines.product_id')
                    ->whereIn('trip_load_lines.trip_id', $tripIds)
                    ->get([
                        'trip_load_lines.opening_units',
                        'trip_load_lines.topup_units',
                        'trip_load_lines.midday_return_units',
                        'trip_load_lines.breakage_units',
                        'trip_load_lines.counted_on_return_units',
                        'products.units_per_case',
                    ]);

                foreach ($lines as $l) {
                    $sold = max(0, (int) $l->opening_units + (int) $l->topup_units - (int) $l->midday_return_units - (int) $l->breakage_units - (int) ($l->counted_on_return_units ?? 0));
                    $casesDelivered += intdiv($sold, max(1, (int) $l->units_per_case));
                }
            }

            $totalCost = Rounding::money($fuelCost->plus($mntCost)->plus($driverCost));
            $lPer100 = $distanceKm > 0
                ? (string) $fuelLitres->multipliedBy(100)->dividedBy($distanceKm, 2, RoundingMode::HalfUp)
                : '0.00';
            $costPerTrip = $tripsCount > 0
                ? (string) $totalCost->dividedBy($tripsCount, 2, RoundingMode::HalfUp)
                : '0.00';
            $costPerCase = $casesDelivered > 0
                ? (string) $totalCost->dividedBy($casesDelivered, 2, RoundingMode::HalfUp)
                : '0.00';

            $isDelivery = $trips->contains(static fn (object $t): bool => (string) $t->trip_type === 'delivery');
            if ($isDelivery) {
                $delCost = $delCost->plus($totalCost);
                $delCases += $casesDelivered;
            } else {
                $vanCost = $vanCost->plus($totalCost);
                $vanCases += $casesDelivered;
            }

            $vehicleRows[] = [
                'vehicle_id' => $v->id,
                'plate' => $v->plate,
                'distance_km' => $distanceKm,
                'litres' => (string) $fuelLitres,
                'litres_per_100km' => $lPer100,
                'fuel_cost' => (string) $fuelCost,
                'maintenance_cost' => (string) $mntCost,
                'driver_cost' => (string) $driverCost,
                'total_cost' => (string) $totalCost,
                'trips_count' => $tripsCount,
                'cases_delivered' => $casesDelivered,
                'cost_per_trip' => $costPerTrip,
                'cost_per_case' => $costPerCase,
            ];
        }

        $vanCost = Rounding::money($vanCost);
        $delCost = Rounding::money($delCost);

        return [
            'branch_id' => $branchId,
            'period' => $period,
            'vehicles' => $vehicleRows,
            'channels' => [
                'depot' => [
                    'vehicle_cost' => '0.00',
                    'cases_delivered' => 0,
                    'cost_per_case' => '0.00',
                ],
                'van' => [
                    'vehicle_cost' => (string) $vanCost,
                    'cases_delivered' => $vanCases,
                    'cost_per_case' => $vanCases > 0 ? (string) $vanCost->dividedBy($vanCases, 2, RoundingMode::HalfUp) : '0.00',
                ],
                'delivery' => [
                    'vehicle_cost' => (string) $delCost,
                    'cases_delivered' => $delCases,
                    'cost_per_case' => $delCases > 0 ? (string) $delCost->dividedBy($delCases, 2, RoundingMode::HalfUp) : '0.00',
                ],
            ],
        ];
    }
}
