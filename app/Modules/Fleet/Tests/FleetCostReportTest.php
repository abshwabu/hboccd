<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Fleet\Contracts\FleetCostReportContract;
use App\Modules\Fleet\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('FleetCostReportService computes cost per vehicle, per trip, per case, litres/100km, and depot vs van channel economics', function (): void {
    $this->seed([BranchSeeder::class, CatalogDemoSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $user = User::factory()->create();
    $empId = (int) DB::table('employees')->insertGetId([
        'employee_no' => 'EMP-COST-1',
        'branch_id' => $sha->id,
        'full_name' => 'Driver Cost',
        'position' => 'Driver',
        'department' => 'Fleet',
        'hire_date' => '2026-01-01',
        'status' => 'active',
        'base_salary' => '10000.00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var Vehicle $vehicle */
    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'plate' => 'OR-3-COST-1',
        'type' => 'van',
        'make_model' => 'Isuzu NPR',
        'branch_id' => $sha->id,
        'assigned_driver_id' => $empId,
    ]);

    // Fuel: 50L, 4,000.00; Maintenance: 2,000.00; Driver: 10,000.00 => Total = 16,000.00
    DB::table('fuel_logs')->insert([
        'branch_id' => $sha->id,
        'vehicle_id' => $vehicle->id,
        'date' => '2026-12-10',
        'litres' => '50.00',
        'unit_price' => '80.0000',
        'total' => '4000.00',
        'odometer_km' => 10500,
        'station' => 'Total',
        'entered_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('work_orders')->insert([
        'wo_no' => 'WO-COST-1',
        'branch_id' => $sha->id,
        'vehicle_id' => $vehicle->id,
        'type' => 'preventive',
        'description' => 'Service',
        'opened_by' => $user->id,
        'status' => 'done',
        'labour_cost' => '1000.00',
        'parts_cost' => '1000.00',
        'total_cost' => '2000.00',
        'completed_at' => '2026-12-12 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $routeId = (int) DB::table('routes')->insertGetId(['branch_id' => $sha->id, 'code' => 'RT-C1', 'name' => 'Cost Route', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $tripId = (int) DB::table('trips')->insertGetId([
        'trip_no' => 'VL-COST-1',
        'branch_id' => $sha->id,
        'trip_type' => 'van',
        'vehicle' => 'OR-3-COST-1',
        'vehicle_id' => $vehicle->id,
        'distance_km' => 250,
        'salesman_id' => $user->id,
        'route_id' => $routeId,
        'trip_date' => '2026-12-10',
        'status' => 'signed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('trip_load_lines')->insert([
        'trip_id' => $tripId,
        'product_id' => $cokeRgbId,
        'opening_units' => 2400, // 100 cases
        'topup_units' => 0,
        'midday_return_units' => 0,
        'breakage_units' => 0,
        'counted_on_return_units' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var FleetCostReportContract $report */
    $report = app(FleetCostReportContract::class);
    $summary = $report->monthlySummary($sha->id, '2026-12');

    expect($summary['vehicles'][0]['total_cost'])->toBe('16000.00');
    expect($summary['vehicles'][0]['litres_per_100km'])->toBe('20.00'); // 50L / 250km * 100 = 20.00
    expect($summary['vehicles'][0]['cost_per_case'])->toBe('160.00');   // 16,000 / 100 = 160.00
    expect($summary['channels']['depot']['vehicle_cost'])->toBe('0.00');
    expect($summary['channels']['van']['cost_per_case'])->toBe('160.00');
});
