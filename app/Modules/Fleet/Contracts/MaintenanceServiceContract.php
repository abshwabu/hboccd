<?php

namespace App\Modules\Fleet\Contracts;

use App\Models\User;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use Carbon\CarbonInterface;

interface MaintenanceServiceContract
{
    public function openWorkOrder(
        Vehicle $vehicle,
        string $type,
        string $description,
        User $opener,
        ?int $maintenancePlanId = null,
    ): WorkOrder;

    public function approveWorkOrder(WorkOrder $workOrder, User $approver): WorkOrder;

    public function startWorkOrder(WorkOrder $workOrder): WorkOrder;

    public function completeWorkOrder(
        WorkOrder $workOrder,
        string $labourCost,
        string $partsCost,
        string $downtimeHours,
        ?string $vendor,
        User $actor,
    ): WorkOrder;

    /**
     * Due-soon maintenance plan alerts by km and date.
     *
     * @return list<array{plan_id: int, vehicle_id: int, plate: string, task: string, reason: string}>
     */
    public function dueSoonAlerts(int $branchId, int $kmLead = 500, int $daysLead = 14, ?CarbonInterface $asOf = null): array;
}
