<?php

namespace App\Modules\Hr;

use App\Modules\Hr\Contracts\AttendanceLeaveServiceContract;
use App\Modules\Hr\Contracts\EmployeeServiceContract;
use App\Modules\Hr\Contracts\OperatorLicenceCheck;
use App\Modules\Hr\Contracts\PayrollRunServiceContract;
use App\Modules\Hr\Contracts\SafetyAndTargetsServiceContract;
use App\Modules\Hr\Imports\EmployeesImportDefinition;
use App\Modules\Hr\Listeners\RecordHrShortageOnVanShortage;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrShortageRecovery;
use App\Modules\Hr\Models\LeaveBalance;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use App\Modules\Hr\Models\Shift;
use App\Modules\Hr\Models\ShiftAssignment;
use App\Modules\Hr\Policies\HrPolicy;
use App\Modules\Hr\Services\AttendanceLeaveService;
use App\Modules\Hr\Services\EmployeeService;
use App\Modules\Hr\Services\PayrollCalculator;
use App\Modules\Hr\Services\PayrollRunService;
use App\Modules\Hr\Services\RealOperatorLicenceCheck;
use App\Modules\Hr\Services\SafetyAndTargetsService;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Van\Events\ShortageRecoveryRequested;
use Illuminate\Support\Facades\Event;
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

        $this->app->singleton(PayrollCalculator::class);
        $this->app->singleton(PayrollRunService::class);
        $this->app->alias(PayrollRunService::class, PayrollRunServiceContract::class);

        $this->app->singleton(RealOperatorLicenceCheck::class);
        $this->app->alias(RealOperatorLicenceCheck::class, OperatorLicenceCheck::class);

        $this->app->singleton(SafetyAndTargetsService::class);
        $this->app->alias(SafetyAndTargetsService::class, SafetyAndTargetsServiceContract::class);
    }

    public function boot(): void
    {
        Gate::policy(Employee::class, HrPolicy::class);
        Gate::policy(AttendanceRecord::class, HrPolicy::class);
        Gate::policy(HrShortageRecovery::class, HrPolicy::class);
        Gate::policy(LeaveBalance::class, HrPolicy::class);
        Gate::policy(LeaveRequest::class, HrPolicy::class);
        Gate::policy(PayrollRun::class, HrPolicy::class);
        Gate::policy(Payslip::class, HrPolicy::class);
        Gate::policy(Shift::class, HrPolicy::class);
        Gate::policy(ShiftAssignment::class, HrPolicy::class);

        Event::listen(ShortageRecoveryRequested::class, RecordHrShortageOnVanShortage::class);

        $this->loadRoutesFrom(__DIR__.'/Routes/api.php');

        if ($this->app->bound(ImportRegistryContract::class)) {
            $this->app->make(ImportRegistryContract::class)->register(new EmployeesImportDefinition);
        }
    }
}
