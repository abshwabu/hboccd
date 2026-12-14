<?php

namespace App\Modules\Warehouse;

use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Warehouse\Console\Commands\VerifyStockLedgerCommand;
use App\Modules\Warehouse\Contracts\FefoAllocatorContract;
use App\Modules\Warehouse\Contracts\FefoGuardContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Contracts\StockTransferServiceContract;
use App\Modules\Warehouse\Imports\LocationsImportDefinition;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockTransfer;
use App\Modules\Warehouse\Models\Zone;
use App\Modules\Warehouse\Policies\StockTransferPolicy;
use App\Modules\Warehouse\Policies\WarehouseStructurePolicy;
use App\Modules\Warehouse\Services\FefoAllocator;
use App\Modules\Warehouse\Services\FefoGuard;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
use App\Modules\Warehouse\Services\StockService;
use App\Modules\Warehouse\Services\StockTransferService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class WarehouseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StockLedgerVerifier::class);
        $this->app->singleton(FefoAllocator::class);
        $this->app->alias(FefoAllocator::class, FefoAllocatorContract::class);
        $this->app->singleton(FefoGuard::class);
        $this->app->alias(FefoGuard::class, FefoGuardContract::class);
        $this->app->singleton(StockService::class);
        $this->app->alias(StockService::class, StockServiceContract::class);
        $this->app->singleton(StockTransferService::class);
        $this->app->alias(StockTransferService::class, StockTransferServiceContract::class);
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
        Gate::policy(StockTransfer::class, StockTransferPolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $this->app->make(ImportRegistryContract::class)
                ->register($this->app->make(LocationsImportDefinition::class));
        }
    }
}
