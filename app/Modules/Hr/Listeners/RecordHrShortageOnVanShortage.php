<?php

namespace App\Modules\Hr\Listeners;

use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrShortageRecovery;
use App\Modules\Van\Events\ShortageRecoveryRequested;

class RecordHrShortageOnVanShortage
{
    public function handle(ShortageRecoveryRequested $event): void
    {
        $employeeId = Employee::withoutGlobalScopes()
            ->where('branch_id', $event->branchId)
            ->where('user_id', $event->salesmanId)
            ->value('id');

        if ($employeeId === null) {
            return;
        }

        HrShortageRecovery::withoutGlobalScopes()->firstOrCreate(
            ['van_shortage_recovery_id' => $event->shortageRecoveryId],
            [
                'branch_id' => $event->branchId,
                'employee_id' => (int) $employeeId,
                'amount' => $event->amount,
                'status' => HrShortageRecovery::STATUS_PENDING,
            ],
        );
    }
}
