<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Fleet\Contracts\FuelAndOdometerServiceContract;
use App\Modules\Fleet\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('fuel logs compute exact totals, flag inconsistent odometers and abnormal fuel economy, and trips record distance', function (): void {
    $this->seed([BranchSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $user = User::factory()->create();
    /** @var Vehicle $vehicle */
    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'plate' => 'OR-3-FUEL-1',
        'type' => 'van',
        'make_model' => 'Isuzu NPR',
        'branch_id' => $sha->id,
        'odometer_km' => 10000,
    ]);

    /** @var FuelAndOdometerServiceContract $svc */
    $svc = app(FuelAndOdometerServiceContract::class);

    // 2 baseline fills: 200 km / 20 L = 10.00 km/L each
    $f1 = $svc->recordFuelLog($vehicle, ['date' => '2026-12-01', 'litres' => '20.00', 'unit_price' => '85.5000', 'odometer_km' => 10200, 'station' => 'Total SHA'], $user);
    expect($f1->total)->toBe('1710.00');
    expect($f1->km_per_litre)->toBe('10.00');
    expect($f1->odometer_flag)->toBeFalse();

    $svc->recordFuelLog($vehicle->refresh(), ['date' => '2026-12-05', 'litres' => '20.00', 'unit_price' => '85.5000', 'odometer_km' => 10400, 'station' => 'Total SHA'], $user);

    // Abnormal fuel economy: only 50 km on 25 L = 2.00 km/L vs rolling avg 10.00 km/L -> flagged!
    $f3 = $svc->recordFuelLog($vehicle->refresh(), ['date' => '2026-12-10', 'litres' => '25.00', 'unit_price' => '85.5000', 'odometer_km' => 10450, 'station' => 'Total SHA'], $user);
    expect($f3->abnormal_economy_flag)->toBeTrue();

    // Inconsistent odometer: 10,400 < 10,450 -> flagged!
    $f4 = $svc->recordFuelLog($vehicle->refresh(), ['date' => '2026-12-11', 'litres' => '10.00', 'unit_price' => '85.5000', 'odometer_km' => 10400, 'station' => 'Total SHA'], $user);
    expect($f4->odometer_flag)->toBeTrue();

    // Trip odometer out/in computes distance
    $routeId = (int) DB::table('routes')->insertGetId(['branch_id' => $sha->id, 'code' => 'RT-ODO', 'name' => 'Odo Route', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $tripId = (int) DB::table('trips')->insertGetId([
        'trip_no' => 'VL-ODO-1',
        'branch_id' => $sha->id,
        'trip_type' => 'van',
        'vehicle' => 'OR-3-FUEL-1',
        'vehicle_id' => $vehicle->id,
        'salesman_id' => $user->id,
        'route_id' => $routeId,
        'trip_date' => '2026-12-15',
        'status' => 'on_route',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $svc->recordTripOdometerOut($tripId, 10450);
    $res = $svc->recordTripOdometerIn($tripId, 10585);
    expect($res['distance_km'])->toBe(135);
    expect($res['inconsistent'])->toBeFalse();
});
