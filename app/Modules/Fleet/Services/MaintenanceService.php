<?php

namespace App\Modules\Fleet\Services;

use App\Models\User;
use App\Modules\Fleet\Contracts\MaintenanceServiceContract;
use App\Modules\Fleet\Events\WorkOrderCompleted;
use App\Modules\Fleet\Models\MaintenancePlan;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use App\Support\Rounding;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class MaintenanceService implements MaintenanceServiceContract
{
    public function openWorkOrder(
        Vehicle $vehicle,
        string $type,
        string $description,
        User $opener,
        ?int $maintenancePlanId = null,
    ): WorkOrder {
        $woNo = 'WO-'.$vehicle->branch_id.'-'.strtoupper(substr(md5(uniqid((string) $vehicle->id, true)), 0, 8));

        /** @var WorkOrder $wo */
        $wo = WorkOrder::withoutGlobalScopes()->create([
            'wo_no' => $woNo,
            'branch_id' => $vehicle->branch_id,
            'vehicle_id' => $vehicle->id,
            'maintenance_plan_id' => $maintenancePlanId,
            'type' => $type,
            'description' => $description,
            'opened_by' => $opener->id,
            'status' => WorkOrder::STATUS_REQUESTED,
        ]);

        return $wo;
    }

    public function approveWorkOrder(WorkOrder $workOrder, User $approver): WorkOrder
    {
        if ($workOrder->opened_by === $approver->id) {
            throw new DomainException('Separation of duties violation: the opener of a work order cannot approve it.');
        }

        $workOrder->forceFill([
            'approved_by' => $approver->id,
            'status' => WorkOrder::STATUS_APPROVED,
        ])->save();

        return $workOrder->refresh();
    }

    public function startWorkOrder(WorkOrder $workOrder): WorkOrder
    {
        return DB::transaction(function () use ($workOrder): WorkOrder {
            $workOrder->forceFill(['status' => WorkOrder::STATUS_IN_PROGRESS])->save();

            Vehicle::withoutGlobalScopes()
                ->where('id', $workOrder->vehicle_id)
                ->update(['status' => Vehicle::STATUS_MAINTENANCE, 'updated_at' => now()]);

            return $workOrder->refresh();
        });
    }

    public function completeWorkOrder(
        WorkOrder $workOrder,
        string $labourCost,
        string $partsCost,
        string $downtimeHours,
        ?string $vendor,
        User $actor,
    ): WorkOrder {
        $labour = Rounding::money($labourCost);
        $parts = Rounding::money($partsCost);
        $total = Rounding::money($labour->plus($parts));
        $downtime = Rounding::money($downtimeHours);

        return DB::transaction(function () use ($workOrder, $labour, $parts, $total, $downtime, $vendor): WorkOrder {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            $workOrder->forceFill([
                'status' => WorkOrder::STATUS_DONE,
                'vendor' => $vendor,
                'labour_cost' => (string) $labour,
                'parts_cost' => (string) $parts,
                'total_cost' => (string) $total,
                'downtime_hours' => (string) $downtime,
                'completed_at' => $now,
            ])->save();

            /** @var Vehicle|null $vehicle */
            $vehicle = Vehicle::withoutGlobalScopes()->find($workOrder->vehicle_id);
            if ($vehicle !== null) {
                $vehicle->forceFill([
                    'status' => Vehicle::STATUS_ACTIVE,
                    'last_service_on' => $now->toDateString(),
                ])->save();

                if ($workOrder->maintenance_plan_id !== null) {
                    /** @var MaintenancePlan|null $plan */
                    $plan = MaintenancePlan::withoutGlobalScopes()->find($workOrder->maintenance_plan_id);
                    if ($plan !== null) {
                        $plan->forceFill([
                            'last_done_odometer' => $vehicle->odometer_km,
                            'last_done_on' => $now->toDateString(),
                            'next_due_km' => $plan->interval_km !== null ? $vehicle->odometer_km + $plan->interval_km : null,
                            'next_due_on' => $plan->interval_days !== null ? $now->addDays($plan->interval_days)->toDateString() : null,
                        ])->save();
                    }
                }
            }

            WorkOrderCompleted::dispatch(
                $workOrder->branch_id,
                $workOrder->id,
                $workOrder->wo_no,
                $workOrder->vehicle_id,
                (string) $labour,
                (string) $parts,
                (string) $total,
                $now->toIso8601String(),
            );

            return $workOrder->refresh();
        });
    }

    public function dueSoonAlerts(int $branchId, int $kmLead = 500, int $daysLead = 14, ?CarbonInterface $asOf = null): array
    {
        $today = ($asOf !== null ? CarbonImmutable::instance($asOf) : CarbonImmutable::now('Africa/Addis_Ababa'))->startOfDay();
        $dateCutoff = $today->addDays($daysLead)->toDateString();

        $plans = MaintenancePlan::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->get();

        $vehicles = Vehicle::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->get()
            ->keyBy('id');

        $alerts = [];
        foreach ($plans as $plan) {
            /** @var Vehicle|null $v */
            $v = $vehicles->get($plan->vehicle_id);
            if ($v === null) {
                continue;
            }

            $reasons = [];
            if ($plan->next_due_km !== null && ($v->odometer_km + $kmLead) >= $plan->next_due_km) {
                $reasons[] = "Odometer {$v->odometer_km} km approaching due {$plan->next_due_km} km";
            }
            if ($plan->next_due_on !== null && $plan->next_due_on->toDateString() <= $dateCutoff) {
                $reasons[] = "Due date {$plan->next_due_on->toDateString()} within {$daysLead} days";
            }

            if ($reasons !== []) {
                $alerts[] = [
                    'plan_id' => $plan->id,
                    'vehicle_id' => $v->id,
                    'plate' => $v->plate,
                    'task' => $plan->task,
                    'reason' => implode('; ', $reasons),
                ];
            }
        }

        return $alerts;
    }
}
