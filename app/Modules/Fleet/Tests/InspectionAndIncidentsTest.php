<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Fleet\Contracts\FleetIncidentServiceContract;
use App\Modules\Fleet\Models\Incident;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('failed pre-trip inspection blocks gate-out and auto-opens a corrective work order, and incidents require police report for accident/theft', function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class, ChecklistTemplateSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $secRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $inspector = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $inspector->id,
        'role_id' => $secRoleId,
        'branch_id' => $sha->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var Vehicle $vehicle */
    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'plate' => 'OR-3-INS-1',
        'type' => 'van',
        'make_model' => 'Isuzu NPR',
        'branch_id' => $sha->id,
    ]);

    $dispatchId = (int) DB::table('dispatch_sheets')->insertGetId([
        'sheet_no' => 'DSP-FLT-001',
        'branch_id' => $sha->id,
        'vehicle_id' => $vehicle->id,
        'driver_or_salesman' => 'Driver A',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var VehicleInspectionGate $gate */
    $gate = app(VehicleInspectionGate::class);
    $gate->inspect($sha->id, $dispatchId, [
        'tyres' => true,
        'lights' => true,
        'brakes' => false, // critical failure!
        'tarp' => true,
        'fuel' => true,
        'cleanliness' => true,
    ], $inspector);

    // Gate-out blocked
    expect(fn () => $gate->assertPassed($dispatchId))->toThrow(DomainException::class);

    // Corrective work order automatically opened
    $wo = WorkOrder::withoutGlobalScopes()->where('vehicle_id', $vehicle->id)->first();
    expect($wo)->not->toBeNull();
    expect($wo->type)->toBe(WorkOrder::TYPE_CORRECTIVE);

    // Incidents: accident without police_report_ref rejected; with ref accepted
    /** @var FleetIncidentServiceContract $incidents */
    $incidents = app(FleetIncidentServiceContract::class);
    expect(fn () => $incidents->recordIncident($vehicle, [
        'type' => Incident::TYPE_ACCIDENT,
        'occurred_at' => '2026-12-15 10:00:00',
        'location' => 'Shashemene Highway',
        'description' => 'Minor fender collision',
    ]))->toThrow(DomainException::class, 'police_report_ref');

    $inc = $incidents->recordIncident($vehicle, [
        'type' => Incident::TYPE_ACCIDENT,
        'occurred_at' => '2026-12-15 10:00:00',
        'location' => 'Shashemene Highway',
        'description' => 'Minor fender collision',
        'police_report_ref' => 'POL-SHA-441',
        'estimated_loss' => '12000.00',
    ]);
    expect($inc->estimated_loss)->toBe('12000.00');
});
