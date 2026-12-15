<?php

namespace App\Modules\Fleet;

use App\Modules\Fleet\Contracts\FleetVehicleServiceContract;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Policies\FleetPolicy;
use App\Modules\Fleet\Services\FleetVehicleService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class FleetServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FleetVehicleService::class);
        $this->app->alias(FleetVehicleService::class, FleetVehicleServiceContract::class);
    }

    public function boot(): void
    {
        Gate::policy(Vehicle::class, FleetPolicy::class);
    }
}
