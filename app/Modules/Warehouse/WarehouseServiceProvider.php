<?php

namespace App\Modules\Warehouse;

use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Warehouse\Console\Commands\VerifyStockLedgerCommand;
use App\Modules\Warehouse\Contracts\CountPlannerContract;
use App\Modules\Warehouse\Contracts\FefoAllocatorContract;
use App\Modules\Warehouse\Contracts\FefoGuardContract;
use App\Modules\Warehouse\Contracts\StockQueryServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Contracts\StockTransferServiceContract;
use App\Modules\Warehouse\Imports\LocationsImportDefinition;
use App\Modules\Warehouse\Imports\OpeningStockImportDefinition;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\CountSession;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockTransfer;
use App\Modules\Warehouse\Models\Zone;
use App\Modules\Warehouse\Policies\CountPolicy;
use App\Modules\Warehouse\Policies\StockTransferPolicy;
use App\Modules\Warehouse\Policies\WarehouseStructurePolicy;
use App\Modules\Warehouse\Services\CountPlanner;
use App\Modules\Warehouse\Services\FefoAllocator;
use App\Modules\Warehouse\Services\FefoGuard;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
use App\Modules\Warehouse\Services\StockQueryService;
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
        $this->app->singleton(StockQueryService::class);
        $this->app->alias(StockQueryService::class, StockQueryServiceContract::class);
        $this->app->singleton(CountPlanner::class);
        $this->app->alias(CountPlanner::class, CountPlannerContract::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'warehouse');
        if ($this->app->runningInConsole()) {
            $this->commands([
                VerifyStockLedgerCommand::class,
            ]);
        }
        Gate::policy(Zone::class, WarehouseStructurePolicy::class);
        Gate::policy(Location::class, WarehouseStructurePolicy::class);
        Gate::policy(Batch::class, WarehouseStructurePolicy::class);
        Gate::policy(StockTransfer::class, StockTransferPolicy::class);
        Gate::policy(CountSession::class, CountPolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $registry = $this->app->make(ImportRegistryContract::class);
            $registry->register($this->app->make(LocationsImportDefinition::class));
            $registry->register($this->app->make(OpeningStockImportDefinition::class));
        }
    }
}
