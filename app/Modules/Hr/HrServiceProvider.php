<?php

namespace App\Modules\Hr;

use App\Modules\Hr\Contracts\EmployeeServiceContract;
use App\Modules\Hr\Imports\EmployeesImportDefinition;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Policies\HrPolicy;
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
    }

    public function boot(): void
    {
        Gate::policy(Employee::class, HrPolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $this->app->make(ImportRegistryContract::class)->register(new EmployeesImportDefinition);
        }
    }
}
