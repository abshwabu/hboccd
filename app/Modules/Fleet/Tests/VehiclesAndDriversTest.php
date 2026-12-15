<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Fleet\Contracts\FleetVehicleServiceContract;
use App\Modules\Fleet\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('vehicle eligibility checks HR driving licence, expired insurance/inspection, 30/14/7-day alerts, and plate backfill', function (): void {
    $this->seed([BranchSeeder::class, SettingsSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $now = CarbonImmutable::parse('2026-12-15', 'Africa/Addis_Ababa');
    $driverUser = User::factory()->create();
    $empId = (int) DB::table('employees')->insertGetId([
        'employee_no' => 'EMP-FLT-01',
        'branch_id' => $sha->id,
        'full_name' => 'Tesfaye Driver',
        'position' => 'Driver',
        'department' => 'Fleet',
        'hire_date' => '2026-01-01',
        'status' => 'active',
        'user_id' => $driverUser->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var Vehicle $vehicle */
    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'plate' => 'OR-3-55112',
        'type' => 'van',
        'make_model' => 'Isuzu NPR',
        'branch_id' => $sha->id,
        'capacity_units' => 4800,
        'capacity_kg' => '3500.00',
        'weight_limit_kg' => '4000.00',
        'assigned_driver_id' => $empId,
        'insurance_expires_on' => $now->addDays(10)->toDateString(),
        'roadworthiness_expires_on' => $now->addDays(5)->toDateString(),
        'odometer_km' => 42000,
    ]);

    /** @var FleetVehicleServiceContract $fleet */
    $fleet = app(FleetVehicleServiceContract::class);

    // Driver has no driving licence yet -> blocked
    $check1 = $fleet->checkDispatchEligibility($vehicle, $driverUser->id, $now);
    expect($check1['eligible'])->toBeFalse();
    expect($check1['status'])->toBe('blocked');

    // Add valid HR driving licence -> eligible
    DB::table('licences')->insert([
        'branch_id' => $sha->id,
        'employee_id' => $empId,
        'type' => 'driving',
        'number' => 'DL-9901',
        'expires_on' => $now->addYear()->toDateString(),
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $check2 = $fleet->checkDispatchEligibility($vehicle, $driverUser->id, $now);
    expect($check2['eligible'])->toBeTrue();

    // Alerts at 14-day (insurance: 10d) and 7-day (roadworthiness: 5d) thresholds
    $alerts = $fleet->expiringDocumentAlerts($sha->id, $now);
    expect($alerts)->toHaveCount(2);
    expect(collect($alerts)->pluck('threshold_days')->sort()->values()->all())->toBe([7, 14]);

    // Expired insurance blocks dispatch
    $vehicle->forceFill(['insurance_expires_on' => $now->subDay()->toDateString()])->save();
    expect($fleet->checkDispatchEligibility($vehicle->refresh(), $driverUser->id, $now)['eligible'])->toBeFalse();

    // Backfill vehicle_id on trips matching plate
    $routeId = (int) DB::table('routes')->insertGetId([
        'branch_id' => $sha->id,
        'code' => 'RT-FLT-1',
        'name' => 'Fleet Route',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $tripId = (int) DB::table('trips')->insertGetId([
        'trip_no' => 'VL-FLT-001',
        'branch_id' => $sha->id,
        'trip_type' => 'van',
        'vehicle' => 'OR-3-55112',
        'salesman_id' => $driverUser->id,
        'route_id' => $routeId,
        'trip_date' => '2026-12-15',
        'status' => 'requested',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    expect($fleet->backfillVehicleLinks($sha->id))->toBe(1);
    expect((int) DB::table('trips')->where('id', $tripId)->value('vehicle_id'))->toBe($vehicle->id);
});
