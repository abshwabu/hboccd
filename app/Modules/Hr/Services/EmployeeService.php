<?php

namespace App\Modules\Hr\Services;

use App\Models\User;
use App\Modules\Hr\Contracts\EmployeeServiceContract;
use App\Modules\Hr\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class EmployeeService implements EmployeeServiceContract
{
    public function create(array $data, User $actor): Employee
    {
        /** @var Employee $employee */
        $employee = Employee::withoutGlobalScopes()->create($data);

        return $employee;
    }

    public function terminate(Employee $employee, User $actor, ?string $reason = null): Employee
    {
        return DB::transaction(function () use ($employee): Employee {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            $employee->forceFill([
                'status' => Employee::STATUS_TERMINATED,
                'terminated_at' => $now,
            ])->save();

            if ($employee->user_id !== null) {
                DB::table('users')
                    ->where('id', $employee->user_id)
                    ->update(['is_active' => false, 'updated_at' => $now]);
            }

            return $employee->refresh();
        });
    }

    public function linkUser(Employee $employee, User $user, User $actor): Employee
    {
        $employee->forceFill(['user_id' => $user->id])->save();

        return $employee->refresh();
    }

    public function canViewSensitive(User $user, ?int $branchId = null): bool
    {
        return DB::table('role_assignments')
            ->join('roles', 'roles.id', '=', 'role_assignments.role_id')
            ->where('role_assignments.user_id', $user->id)
            ->whereIn('roles.name', ['HR Officer', 'Owner/General Manager'])
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('role_assignments.branch_id');
                if ($branchId !== null) {
                    $q->orWhere('role_assignments.branch_id', $branchId);
                }
            })
            ->exists();
    }

    public function serializeForViewer(Employee $employee, User $viewer): array
    {
        $base = [
            'id' => $employee->id,
            'employee_no' => $employee->employee_no,
            'branch_id' => $employee->branch_id,
            'full_name' => $employee->full_name,
            'position' => $employee->position,
            'department' => $employee->department,
            'hire_date' => $employee->hire_date->toDateString(),
            'contract_type' => $employee->contract_type,
            'status' => $employee->status,
            'user_id' => $employee->user_id,
            'phone' => $employee->phone,
        ];

        if ($this->canViewSensitive($viewer, $employee->branch_id)) {
            $base['id_number'] = $employee->id_number;
            $base['bank_account_ref'] = $employee->bank_account_ref;
            $base['pension_no'] = $employee->pension_no;
            $base['base_salary'] = $employee->base_salary;
        }

        return $base;
    }
}
