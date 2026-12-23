<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Fleet\Filament\Pages\FleetCostDashboardPage;
use App\Modules\Fleet\Filament\Pages\FleetOperationsPage;
use App\Modules\Fleet\Models\Incident;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class, ChecklistTemplateSeeder::class]);
});

it('serves back-office fleet operations and cost dashboard pages and field PWA endpoints', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();

    $manager = User::factory()->create();
    $roleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $manager->id,
        'role_id' => $roleId,
        'branch_id' => $branch->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'plate' => 'ET-SCR-101',
        'type' => 'van',
        'make_model' => 'Isuzu NPR',
        'odometer_km' => 5000,
        'insurance_expires_on' => now()->addDays(5)->toDateString(),
        'status' => Vehicle::STATUS_ACTIVE,
    ]);

    Incident::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'vehicle_id' => $vehicle->id,
        'type' => Incident::TYPE_BREAKDOWN,
        'occurred_at' => now()->subDay(),
        'location' => 'Shashemene Highway',
        'description' => 'Flat tyre during delivery run.',
        'estimated_loss' => '1500.00',
    ]);

    app(BranchContextContract::class)->setBranch($branch->id);
    $this->actingAs($manager);

    expect(FleetOperationsPage::canAccess())->toBeTrue();
    expect(FleetCostDashboardPage::canAccess())->toBeTrue();

    $opsPage = new FleetOperationsPage;
    $summary = $opsPage->getSummaryProperty();
    expect($summary['vehicles'])->toHaveCount(1);
    expect($summary['expiry_alerts'])->toHaveCount(1);
    expect($summary['incidents'])->toHaveCount(1);
    expect($summary['incidents'][0]->estimated_loss)->toBe('1500.00');

    $costPage = new FleetCostDashboardPage;
    $costPage->period = now()->format('Y-m');
    $report = $costPage->getReportProperty();
    expect($report['vehicles'])->toHaveCount(1);
    expect($report['channels']['depot']['vehicle_cost'])->toBe('0.00');

    // Field PWA: Fuel receipt capture
    Sanctum::actingAs($manager);
    $fuelResp = $this->postJson('/api/field/v1/fleet/fuel-logs', [
        'vehicle_id' => $vehicle->id,
        'date' => now()->toDateString(),
        'litres' => '40.00',
        'unit_price' => '100.0000',
        'odometer_km' => 5200,
        'station' => 'NOC Shashemene',
        'receipt_photo' => 'attachments/fuel-receipt-101.jpg',
    ]);

    $fuelResp->assertCreated()
        ->assertJsonPath('data.total', '4000.00')
        ->assertJsonPath('data.receipt_photo', 'attachments/fuel-receipt-101.jpg');

    // Field PWA: Driver pre-trip inspection with photos (failed item auto-opens corrective work order)
    $sheetId = DB::table('dispatch_sheets')->insertGetId([
        'branch_id' => $branch->id,
        'sheet_no' => 'DSP-SH-2026-0001',
        'vehicle_id' => $vehicle->id,
        'driver_or_salesman' => 'Driver One',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $inspResp = $this->postJson('/api/field/v1/fleet/pre-trip-inspection', [
        'branch_id' => $branch->id,
        'dispatch_sheet_id' => $sheetId,
        'answers' => [
            'tires_ok' => true,
            'brakes_ok' => false,
            'lights_ok' => true,
            'fluids_ok' => true,
        ],
        'photo_paths' => ['attachments/pretrip-1.jpg', 'attachments/pretrip-2.jpg'],
    ]);

    $inspResp->assertCreated()
        ->assertJsonPath('data.passed', false)
        ->assertJsonPath('data.photo_count', 2);

    expect(WorkOrder::withoutGlobalScopes()->where('vehicle_id', $vehicle->id)->count())->toBe(1);
});
