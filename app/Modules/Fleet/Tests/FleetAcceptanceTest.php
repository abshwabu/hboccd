<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Fleet\Contracts\FleetCostReportContract;
use App\Modules\Fleet\Contracts\FleetVehicleServiceContract;
use App\Modules\Fleet\Contracts\FuelAndOdometerServiceContract;
use App\Modules\Fleet\Contracts\MaintenanceServiceContract;
use App\Modules\Fleet\Models\MaintenancePlan;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        ChecklistTemplateSeeder::class,
    ]);
});

test('1. expiring insurance raises 30/14/7 day alerts and expired insurance blocks dispatch when setting is block', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($branch->id);

    $asOf = CarbonImmutable::parse('2026-06-01');

    Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-EXP-30',
        'type' => 'van',
        'make_model' => 'Isuzu',
        'insurance_expires_on' => $asOf->addDays(30)->toDateString(),
        'status' => Vehicle::STATUS_ACTIVE,
    ]);
    Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-EXP-14',
        'type' => 'van',
        'make_model' => 'Isuzu',
        'insurance_expires_on' => $asOf->addDays(14)->toDateString(),
        'status' => Vehicle::STATUS_ACTIVE,
    ]);
    Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-EXP-07',
        'type' => 'van',
        'make_model' => 'Isuzu',
        'insurance_expires_on' => $asOf->addDays(7)->toDateString(),
        'status' => Vehicle::STATUS_ACTIVE,
    ]);
    $expired = Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-EXP-00',
        'type' => 'van',
        'make_model' => 'Isuzu',
        'insurance_expires_on' => $asOf->subDay()->toDateString(),
        'status' => Vehicle::STATUS_ACTIVE,
    ]);

    /** @var FleetVehicleServiceContract $svc */
    $svc = app(FleetVehicleServiceContract::class);
    $alerts = $svc->expiringDocumentAlerts($branch->id, $asOf);
    $thresholds = array_column($alerts, 'threshold_days');

    expect($thresholds)->toContain(30)->toContain(14)->toContain(7);

    // Expired insurance blocks dispatch when policy is 'block' (default)
    $check = $svc->checkDispatchEligibility($expired, null, $asOf);
    expect($check['eligible'])->toBeFalse();
    expect($check['status'])->toBe('blocked');
});

test('2. failed critical inspection item blocks gate-out and creates a work order; passing allows release', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($branch->id);

    $inspector = User::factory()->create();
    $roleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $inspector->id,
        'role_id' => $roleId,
        'branch_id' => $branch->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-INSP-01',
        'type' => 'truck',
        'make_model' => 'Isuzu FSR',
        'status' => Vehicle::STATUS_ACTIVE,
    ]);

    $sheetId = DB::table('dispatch_sheets')->insertGetId([
        'branch_id' => $branch->id,
        'sheet_no' => 'DSP-ACC-0001',
        'vehicle_id' => $vehicle->id,
        'driver_or_salesman' => 'Driver A',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var VehicleInspectionGate $gate */
    $gate = app(VehicleInspectionGate::class);

    // Fail brakes -> blocks gate-out and auto-opens corrective work order
    $gate->inspect($branch->id, $sheetId, [
        'tyres' => true,
        'lights' => true,
        'brakes' => false,
        'tarp' => true,
        'fuel' => true,
        'cleanliness' => true,
    ], $inspector);

    expect(fn () => $gate->assertPassed($sheetId))->toThrow(DomainException::class);
    expect(WorkOrder::withoutGlobalScopes()->where('vehicle_id', $vehicle->id)->count())->toBe(1);

    // Pass all items -> allows release
    $gate->inspect($branch->id, $sheetId, [
        'tyres' => true,
        'lights' => true,
        'brakes' => true,
        'tarp' => true,
        'fuel' => true,
        'cleanliness' => true,
    ], $inspector);

    $gate->assertPassed($sheetId);
    expect(true)->toBeTrue();
});

test('3. odometer out/in computes distance and fuel economy outlier is flagged', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($branch->id);

    $actor = User::factory()->create();
    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-ODO-01',
        'type' => 'van',
        'make_model' => 'Isuzu NPR',
        'odometer_km' => 10000,
        'status' => Vehicle::STATUS_ACTIVE,
    ]);

    $tripId = DB::table('trips')->insertGetId([
        'branch_id' => $branch->id,
        'trip_no' => 'TRP-ACC-0001',
        'trip_date' => '2026-06-05',
        'route_id' => null,
        'salesman_id' => $actor->id,
        'vehicle_id' => $vehicle->id,
        'vehicle' => $vehicle->plate,
        'status' => 'open',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var FuelAndOdometerServiceContract $fuel */
    $fuel = app(FuelAndOdometerServiceContract::class);
    $fuel->recordTripOdometerOut($tripId, 10000, $actor);
    $result = $fuel->recordTripOdometerIn($tripId, 10250, $actor);
    expect($result['distance_km'])->toBe(250);
    expect($result['inconsistent'])->toBeFalse();

    // Two normal baseline fills (~5 km/L each)
    $fuel->recordFuelLog($vehicle, [
        'date' => '2026-06-06',
        'litres' => '50.00',
        'unit_price' => '100.0000',
        'odometer_km' => 10500,
        'station' => 'Total',
    ], $actor);

    $fuel->recordFuelLog($vehicle, [
        'date' => '2026-06-07',
        'litres' => '50.00',
        'unit_price' => '100.0000',
        'odometer_km' => 10750,
        'station' => 'Total',
    ], $actor);

    // Outlier fill: only 50 km on 50 L (1.00 km/L vs 5.00 km/L avg) -> flagged
    $outlier = $fuel->recordFuelLog($vehicle, [
        'date' => '2026-06-08',
        'litres' => '50.00',
        'unit_price' => '100.0000',
        'odometer_km' => 10800,
        'station' => 'Total',
    ], $actor);

    expect($outlier->abnormal_economy_flag)->toBeTrue();
});

test('4. maintenance plan by km becomes due at interval and vehicle in maintenance cannot be assigned', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($branch->id);

    $opener = User::factory()->create();
    $approver = User::factory()->create();

    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-MNT-01',
        'type' => 'van',
        'make_model' => 'Isuzu NPR',
        'odometer_km' => 15000,
        'status' => Vehicle::STATUS_ACTIVE,
    ]);

    MaintenancePlan::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'vehicle_id' => $vehicle->id,
        'task' => '15,000 km Oil & Filter Service',
        'interval_km' => 5000,
        'interval_days' => null,
        'next_due_km' => 15000,
        'next_due_on' => null,
        'is_active' => true,
    ]);

    /** @var MaintenanceServiceContract $mnt */
    $mnt = app(MaintenanceServiceContract::class);
    $due = $mnt->dueSoonAlerts($branch->id, 0, 0);
    expect($due)->toHaveCount(1);

    // Open, approve & start work order -> vehicle enters maintenance and cannot be assigned
    $wo = $mnt->openWorkOrder($vehicle, WorkOrder::TYPE_PREVENTIVE, 'Oil & Filter', $opener);
    $mnt->approveWorkOrder($wo, $approver);
    $mnt->startWorkOrder($wo);

    $vehicle->refresh();
    expect($vehicle->status)->toBe(Vehicle::STATUS_MAINTENANCE);

    $eligibility = app(FleetVehicleServiceContract::class)->checkDispatchEligibility($vehicle);
    expect($eligibility['eligible'])->toBeFalse();
    expect($eligibility['status'])->toBe('blocked');
});

test('5. cost per case: fuel 1,000.00 + maintenance 500.00 over 300 cases delivered equals 5.00 per case', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($branch->id);

    $actor = User::factory()->create();
    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-CST-300',
        'type' => 'van',
        'make_model' => 'Isuzu NPR',
        'assigned_driver_id' => null,
        'odometer_km' => 2000,
        'status' => Vehicle::STATUS_ACTIVE,
    ]);

    DB::table('fuel_logs')->insert([
        'branch_id' => $branch->id,
        'vehicle_id' => $vehicle->id,
        'date' => '2026-07-10',
        'litres' => '10.00',
        'unit_price' => '100.0000',
        'total' => '1000.00',
        'odometer_km' => 2100,
        'station' => 'NOC',
        'entered_by' => $actor->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('work_orders')->insert([
        'branch_id' => $branch->id,
        'wo_no' => 'WO-ACC-0001',
        'vehicle_id' => $vehicle->id,
        'type' => WorkOrder::TYPE_CORRECTIVE,
        'description' => 'Brake pad replacement',
        'status' => WorkOrder::STATUS_DONE,
        'opened_by' => $actor->id,
        'labour_cost' => '200.00',
        'parts_cost' => '300.00',
        'total_cost' => '500.00',
        'completed_at' => '2026-07-12 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $tripId = DB::table('trips')->insertGetId([
        'branch_id' => $branch->id,
        'trip_no' => 'TRP-ACC-300',
        'trip_date' => '2026-07-15',
        'route_id' => null,
        'salesman_id' => $actor->id,
        'vehicle_id' => $vehicle->id,
        'vehicle' => $vehicle->plate,
        'odometer_out' => 2000,
        'odometer_in' => 2100,
        'distance_km' => 100,
        'status' => 'settled',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->seed(CatalogDemoSeeder::class);
    $productId = (int) DB::table('products')->where('units_per_case', 24)->value('id');

    DB::table('trip_load_lines')->insert([
        'trip_id' => $tripId,
        'product_id' => $productId,
        'opening_units' => 300 * 24, // 300 cases
        'topup_units' => 0,
        'midday_return_units' => 0,
        'breakage_units' => 0,
        'counted_on_return_units' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = app(FleetCostReportContract::class)->monthlySummary($branch->id, '2026-07');

    expect($report['vehicles'])->toHaveCount(1);
    expect($report['vehicles'][0]['fuel_cost'])->toBe('1000.00');
    expect($report['vehicles'][0]['maintenance_cost'])->toBe('500.00');
    expect($report['vehicles'][0]['total_cost'])->toBe('1500.00');
    expect($report['vehicles'][0]['cases_delivered'])->toBe(300);
    expect($report['vehicles'][0]['cost_per_case'])->toBe('5.00');
    expect($report['channels']['depot']['vehicle_cost'])->toBe('0.00');
    expect($report['channels']['van']['cost_per_case'])->toBe('5.00');
});
