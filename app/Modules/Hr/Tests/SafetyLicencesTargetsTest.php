<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Hr\Contracts\OperatorLicenceCheck;
use App\Modules\Hr\Contracts\SafetyAndTargetsServiceContract;
use App\Modules\Hr\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('OperatorLicenceCheck validates active/expired forklift & driving licences, fire drills track twice-a-year compliance, and salesman incentives compute from Module 11 trips', function (): void {
    $this->seed([BranchSeeder::class, CatalogDemoSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $user = User::factory()->create();
    $emp = Employee::withoutGlobalScopes()->create([
        'employee_no' => 'EMP-SAF-01',
        'branch_id' => $sha->id,
        'full_name' => 'Samuel Bekele',
        'position' => 'Driver & Salesman',
        'department' => 'Sales',
        'hire_date' => '2026-01-01',
        'user_id' => $user->id,
    ]);

    $now = CarbonImmutable::parse('2026-12-15', 'Africa/Addis_Ababa');

    // Valid forklift licence expiring in 15 days; expired driving licence
    DB::table('licences')->insert([
        ['branch_id' => $sha->id, 'employee_id' => $emp->id, 'type' => 'forklift', 'number' => 'FL-001', 'expires_on' => $now->addDays(15)->toDateString(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ['branch_id' => $sha->id, 'employee_id' => $emp->id, 'type' => 'driving', 'number' => 'DL-001', 'expires_on' => $now->subDays(5)->toDateString(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
    ]);

    /** @var OperatorLicenceCheck $licenceCheck */
    $licenceCheck = app(OperatorLicenceCheck::class);
    expect($licenceCheck->hasValidLicence($user->id, 'forklift', $now))->toBeTrue();
    expect($licenceCheck->hasValidLicence($user->id, 'driving', $now))->toBeFalse();
    expect(fn () => $licenceCheck->assertValidLicence($user->id, 'driving', $now))->toThrow(DomainException::class);
    expect($licenceCheck->expiringLicences($sha->id, 30, $now))->toHaveCount(2);

    // Fire drill twice-a-year compliance
    /** @var SafetyAndTargetsServiceContract $safety */
    $safety = app(SafetyAndTargetsServiceContract::class);
    expect($safety->fireDrillStatus($sha->id, $now)['due'])->toBeTrue();

    DB::table('fire_drills')->insert([
        ['branch_id' => $sha->id, 'drill_date' => '2026-03-15', 'participants_count' => 25, 'conducted_by' => 'Safety Officer', 'next_due_date' => '2026-09-15', 'created_at' => now(), 'updated_at' => now()],
        ['branch_id' => $sha->id, 'drill_date' => '2026-09-20', 'participants_count' => 28, 'conducted_by' => 'Safety Officer', 'next_due_date' => '2027-03-20', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $drillStatus = $safety->fireDrillStatus($sha->id, $now);
    expect($drillStatus['drills_this_year'])->toBe(2);
    expect($drillStatus['due'])->toBeFalse();

    // Salesman target (100 cases, 1,000 flat bonus + 10/extra case) + signed Module 11 trip selling 120 cases => 1,200.00 ETB
    $cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $routeId = (int) DB::table('routes')->insertGetId([
        'branch_id' => $sha->id,
        'code' => 'RT-HR-1',
        'name' => 'HR Target Route',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $tripId = (int) DB::table('trips')->insertGetId([
        'trip_no' => 'VL-HR-001',
        'branch_id' => $sha->id,
        'trip_type' => 'van',
        'vehicle' => 'OR-3-HR-1',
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
        'opening_units' => 2880, // 120 cases
        'topup_units' => 0,
        'midday_return_units' => 0,
        'breakage_units' => 0,
        'counted_on_return_units' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('sales_targets')->insert([
        'branch_id' => $sha->id,
        'employee_id' => $emp->id,
        'period' => '2026-12',
        'target_cases' => 100,
        'flat_bonus_on_target' => '1000.00',
        'bonus_per_extra_case' => '10.00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $inc = $safety->calculateSalesmanIncentive($sha->id, $emp->id, '2026-12');
    expect($inc['actual_cases'])->toBe(120);
    expect($inc['target_met'])->toBeTrue();
    expect($inc['incentive_etb'])->toBe('1200.00');
});
