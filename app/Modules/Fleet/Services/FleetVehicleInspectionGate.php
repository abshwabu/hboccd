<?php

namespace App\Modules\Fleet\Services;

use App\Models\User;
use App\Modules\Fleet\Contracts\MaintenanceServiceContract;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\DTOs\ChecklistStatusDTO;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Enriched Module 15 VehicleInspectionGate:
 * Evaluates pre-trip checklist items, blocks gate-out on any failed critical item,
 * and automatically opens a corrective WorkOrder for the linked vehicle.
 */
class FleetVehicleInspectionGate implements VehicleInspectionGate
{
    public function __construct(
        private readonly ChecklistServiceContract $checklists,
        private readonly MaintenanceServiceContract $maintenance,
    ) {}

    public function inspect(
        int $branchId,
        int $dispatchSheetId,
        array $answers,
        User $inspector,
    ): ChecklistStatusDTO {
        $subject = $this->dispatchSubject($dispatchSheetId);
        $status = $this->checklists->recordRun('pre_trip_inspection', $subject, $branchId, $answers, $inspector);

        // If any item failed, automatically open a corrective work order on the linked vehicle
        $failedKeys = array_keys(array_filter($answers, static fn (bool $v): bool => ! $v));
        if ($failedKeys !== []) {
            $vehicleId = DB::table('dispatch_sheets')->where('id', $dispatchSheetId)->value('vehicle_id');
            if ($vehicleId !== null) {
                /** @var Vehicle|null $vehicle */
                $vehicle = Vehicle::withoutGlobalScopes()->find((int) $vehicleId);
                if ($vehicle !== null) {
                    $this->maintenance->openWorkOrder(
                        vehicle: $vehicle,
                        type: WorkOrder::TYPE_CORRECTIVE,
                        description: 'Auto-opened from failed pre-trip inspection items: '.implode(', ', $failedKeys),
                        opener: $inspector,
                    );
                }
            }
        }

        return $status;
    }

    public function assertPassed(int $dispatchSheetId): void
    {
        $subject = $this->dispatchSubject($dispatchSheetId);

        if (! $this->checklists->isComplete('pre_trip_inspection', $subject)) {
            throw new DomainException("Pre-trip vehicle inspection failed or is incomplete for dispatch sheet #{$dispatchSheetId}; gate-out is blocked.");
        }
    }

    private function dispatchSubject(int $dispatchSheetId): Model
    {
        $ref = new class extends Model
        {
            protected $table = 'dispatch_sheets';

            public function getMorphClass(): string
            {
                return 'App\\Modules\\Warehouse\\Models\\DispatchSheet';
            }
        };

        $ref->exists = true;
        $ref->setAttribute('id', $dispatchSheetId);

        return $ref;
    }
}
