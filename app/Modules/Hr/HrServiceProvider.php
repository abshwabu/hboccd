<?php

namespace App\Modules\Hr;

use App\Modules\Hr\Contracts\AttendanceLeaveServiceContract;
use App\Modules\Hr\Contracts\EmployeeServiceContract;
use App\Modules\Hr\Imports\EmployeesImportDefinition;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveBalance;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Models\Shift;
use App\Modules\Hr\Models\ShiftAssignment;
use App\Modules\Hr\Policies\HrPolicy;
use App\Modules\Hr\Services\AttendanceLeaveService;
use App\Modules\Hr\Services\EmployeeService;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class HrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(EmployeeService::class);
        $this->app->alias(EmployeeService::class, EmployeeServiceContract::class);

        $this->app->singleton(AttendanceLeaveService::class);
        $this->app->alias(AttendanceLeaveService::class, AttendanceLeaveServiceContract::class);
    }

    public function boot(): void
    {
        Gate::policy(Employee::class, HrPolicy::class);
        Gate::policy(AttendanceRecord::class, HrPolicy::class);
        Gate::policy(LeaveBalance::class, HrPolicy::class);
        Gate::policy(LeaveRequest::class, HrPolicy::class);
        Gate::policy(Shift::class, HrPolicy::class);
        Gate::policy(ShiftAssignment::class, HrPolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $this->app->make(ImportRegistryContract::class)->register(new EmployeesImportDefinition);
        }
    }
}
