<?php

namespace App\Modules\Fleet;

use App\Modules\Fleet\Contracts\FleetCostReportContract;
use App\Modules\Fleet\Contracts\FleetIncidentServiceContract;
use App\Modules\Fleet\Contracts\FleetVehicleServiceContract;
use App\Modules\Fleet\Contracts\FuelAndOdometerServiceContract;
use App\Modules\Fleet\Contracts\MaintenanceServiceContract;
use App\Modules\Fleet\Imports\VehiclesImportDefinition;
use App\Modules\Fleet\Models\FuelLog;
use App\Modules\Fleet\Models\Incident;
use App\Modules\Fleet\Models\MaintenancePlan;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use App\Modules\Fleet\Policies\FleetPolicy;
use App\Modules\Fleet\Services\FleetCostReportService;
use App\Modules\Fleet\Services\FleetIncidentService;
use App\Modules\Fleet\Services\FleetVehicleInspectionGate;
use App\Modules\Fleet\Services\FleetVehicleService;
use App\Modules\Fleet\Services\FuelAndOdometerService;
use App\Modules\Fleet\Services\MaintenanceService;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class FleetServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FleetVehicleService::class);
        $this->app->alias(FleetVehicleService::class, FleetVehicleServiceContract::class);

        $this->app->singleton(FuelAndOdometerService::class);
        $this->app->alias(FuelAndOdometerService::class, FuelAndOdometerServiceContract::class);

        $this->app->singleton(MaintenanceService::class);
        $this->app->alias(MaintenanceService::class, MaintenanceServiceContract::class);

        $this->app->singleton(FleetIncidentService::class);
        $this->app->alias(FleetIncidentService::class, FleetIncidentServiceContract::class);

        $this->app->singleton(FleetCostReportService::class);
        $this->app->alias(FleetCostReportService::class, FleetCostReportContract::class);

        $this->app->singleton(FleetVehicleInspectionGate::class);
        $this->app->singleton(VehicleInspectionGate::class, FleetVehicleInspectionGate::class);
    }

    public function boot(): void
    {
        Gate::policy(Vehicle::class, FleetPolicy::class);
        Gate::policy(FuelLog::class, FleetPolicy::class);
        Gate::policy(Incident::class, FleetPolicy::class);
        Gate::policy(MaintenancePlan::class, FleetPolicy::class);
        Gate::policy(WorkOrder::class, FleetPolicy::class);

        $this->loadRoutesFrom(__DIR__.'/Routes/api.php');

        if ($this->app->bound(ImportRegistryContract::class)) {
            $this->app->make(ImportRegistryContract::class)->register(new VehiclesImportDefinition);
        }
    }
}
