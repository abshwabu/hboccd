<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Fleet\Contracts\FleetVehicleServiceContract;
use App\Modules\Fleet\Contracts\MaintenanceServiceContract;
use App\Modules\Fleet\Events\WorkOrderCompleted;
use App\Modules\Fleet\Models\MaintenancePlan;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

test('work order puts vehicle into maintenance (blocking dispatch), completes with WorkOrderCompleted event, and due-soon alerts fire by km and date', function (): void {
    Event::fake([WorkOrderCompleted::class]);

    $this->seed([BranchSeeder::class, SettingsSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $opener = User::factory()->create();
    $approver = User::factory()->create();

    /** @var Vehicle $vehicle */
    $vehicle = Vehicle::withoutGlobalScopes()->create([
        'plate' => 'OR-3-MNT-1',
        'type' => 'truck',
        'make_model' => 'Isuzu FSR',
        'branch_id' => $sha->id,
        'odometer_km' => 49700,
    ]);

    /** @var MaintenancePlan $plan */
    $plan = MaintenancePlan::withoutGlobalScopes()->create([
        'branch_id' => $sha->id,
        'vehicle_id' => $vehicle->id,
        'task' => '50,000 km Major Service',
        'interval_km' => 10000,
        'interval_days' => 180,
        'next_due_km' => 50000,
        'next_due_on' => '2026-12-20',
    ]);

    /** @var MaintenanceServiceContract $mnt */
    $mnt = app(MaintenanceServiceContract::class);
    /** @var FleetVehicleServiceContract $fleet */
    $fleet = app(FleetVehicleServiceContract::class);

    // Due-soon alert triggered (49,700 + 500 >= 50,000)
    expect($mnt->dueSoonAlerts($sha->id, 500, 14, CarbonImmutable::parse('2026-12-15')))->toHaveCount(1);

    $wo = $mnt->openWorkOrder($vehicle, WorkOrder::TYPE_PREVENTIVE, 'Oil & filters', $opener, $plan->id);
    expect(fn () => $mnt->approveWorkOrder($wo, $opener))->toThrow(DomainException::class, 'Separation of duties');

    $wo = $mnt->approveWorkOrder($wo, $approver);
    $wo = $mnt->startWorkOrder($wo);

    // Vehicle in maintenance is unavailable to dispatch
    expect($vehicle->refresh()->status)->toBe(Vehicle::STATUS_MAINTENANCE);
    expect($fleet->checkDispatchEligibility($vehicle)['eligible'])->toBeFalse();

    // Completing work order restores vehicle active, advances next_due_km, and emits WorkOrderCompleted
    $wo = $mnt->completeWorkOrder($wo, '2500.00', '4500.00', '6.50', 'Shashemene Garage', $approver);
    expect($wo->total_cost)->toBe('7000.00');
    expect($vehicle->refresh()->status)->toBe(Vehicle::STATUS_ACTIVE);
    expect($plan->refresh()->next_due_km)->toBe(59700);

    Event::assertDispatched(WorkOrderCompleted::class);
});
