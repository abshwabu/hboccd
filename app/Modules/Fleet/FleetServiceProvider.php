<?php

namespace App\Modules\Fleet;

use App\Modules\Fleet\Contracts\FleetVehicleServiceContract;
use App\Modules\Fleet\Contracts\FuelAndOdometerServiceContract;
use App\Modules\Fleet\Models\FuelLog;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Policies\FleetPolicy;
use App\Modules\Fleet\Services\FleetVehicleService;
use App\Modules\Fleet\Services\FuelAndOdometerService;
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
    }

    public function boot(): void
    {
        Gate::policy(Vehicle::class, FleetPolicy::class);
        Gate::policy(FuelLog::class, FleetPolicy::class);
    }
}
