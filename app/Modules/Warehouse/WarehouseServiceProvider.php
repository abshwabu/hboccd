<?php

namespace App\Modules\Warehouse;

use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Warehouse\Console\Commands\VerifyStockLedgerCommand;
use App\Modules\Warehouse\Imports\LocationsImportDefinition;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\Zone;
use App\Modules\Warehouse\Policies\WarehouseStructurePolicy;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class WarehouseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StockLedgerVerifier::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                VerifyStockLedgerCommand::class,
            ]);
        }
        Gate::policy(Zone::class, WarehouseStructurePolicy::class);
        Gate::policy(Location::class, WarehouseStructurePolicy::class);
        Gate::policy(Batch::class, WarehouseStructurePolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $this->app->make(ImportRegistryContract::class)
                ->register($this->app->make(LocationsImportDefinition::class));
        }
    }
}
