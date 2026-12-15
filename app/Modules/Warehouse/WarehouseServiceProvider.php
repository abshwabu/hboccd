<?php

namespace App\Modules\Warehouse;

use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Sales\Contracts\DispatchGateway;
use App\Modules\Sales\Contracts\PickListFactory;
use App\Modules\Warehouse\Console\Commands\VerifyStockLedgerCommand;
use App\Modules\Warehouse\Contracts\AdjustmentServiceContract;
use App\Modules\Warehouse\Contracts\BlindCountServiceContract;
use App\Modules\Warehouse\Contracts\CountPlannerContract;
use App\Modules\Warehouse\Contracts\DispatchSheetServiceContract;
use App\Modules\Warehouse\Contracts\FefoAllocatorContract;
use App\Modules\Warehouse\Contracts\FefoGuardContract;
use App\Modules\Warehouse\Contracts\HousekeepingServiceContract;
use App\Modules\Warehouse\Contracts\InvestigationServiceContract;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Contracts\QuarantineAndRecallServiceContract;
use App\Modules\Warehouse\Contracts\StockQueryServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Contracts\StockTransferServiceContract;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use App\Modules\Warehouse\Contracts\WarehouseAlertAndKpiServiceContract;
use App\Modules\Warehouse\Imports\LocationsImportDefinition;
use App\Modules\Warehouse\Imports\OpeningStockImportDefinition;
use App\Modules\Warehouse\Models\AdjustmentRequest;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\CountSession;
use App\Modules\Warehouse\Models\DestructionCertificate;
use App\Modules\Warehouse\Models\DispatchSheet;
use App\Modules\Warehouse\Models\HousekeepingLog;
use App\Modules\Warehouse\Models\Investigation;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\PickList;
use App\Modules\Warehouse\Models\QuarantineCase;
use App\Modules\Warehouse\Models\StockTransfer;
use App\Modules\Warehouse\Models\Zone;
use App\Modules\Warehouse\Policies\CountPolicy;
use App\Modules\Warehouse\Policies\StockTransferPolicy;
use App\Modules\Warehouse\Policies\WarehouseStructurePolicy;
use App\Modules\Warehouse\Services\AdjustmentService;
use App\Modules\Warehouse\Services\BlindCountService;
use App\Modules\Warehouse\Services\CountPlanner;
use App\Modules\Warehouse\Services\DefaultVehicleInspectionGate;
use App\Modules\Warehouse\Services\DispatchSheetService;
use App\Modules\Warehouse\Services\FefoAllocator;
use App\Modules\Warehouse\Services\FefoGuard;
use App\Modules\Warehouse\Services\HousekeepingService;
use App\Modules\Warehouse\Services\InvestigationService;
use App\Modules\Warehouse\Services\PickListService;
use App\Modules\Warehouse\Services\QuarantineAndRecallService;
use App\Modules\Warehouse\Services\RealDispatchGateway;
use App\Modules\Warehouse\Services\RealPickListFactory;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
use App\Modules\Warehouse\Services\StockQueryService;
use App\Modules\Warehouse\Services\StockService;
use App\Modules\Warehouse\Services\StockTransferService;
use App\Modules\Warehouse\Services\WarehouseAlertAndKpiService;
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
        $this->app->singleton(BlindCountService::class);
        $this->app->alias(BlindCountService::class, BlindCountServiceContract::class);
        $this->app->singleton(AdjustmentService::class);
        $this->app->alias(AdjustmentService::class, AdjustmentServiceContract::class);
        $this->app->singleton(WarehouseAlertAndKpiService::class);
        $this->app->alias(WarehouseAlertAndKpiService::class, WarehouseAlertAndKpiServiceContract::class);
        $this->app->singleton(QuarantineAndRecallService::class);
        $this->app->alias(QuarantineAndRecallService::class, QuarantineAndRecallServiceContract::class);
        $this->app->singleton(HousekeepingService::class);
        $this->app->alias(HousekeepingService::class, HousekeepingServiceContract::class);
        $this->app->singleton(InvestigationService::class);
        $this->app->alias(InvestigationService::class, InvestigationServiceContract::class);
        $this->app->singleton(PickListService::class);
        $this->app->alias(PickListService::class, PickListServiceContract::class);
        $this->app->singleton(DispatchSheetService::class);
        $this->app->alias(DispatchSheetService::class, DispatchSheetServiceContract::class);
        $this->app->singleton(DefaultVehicleInspectionGate::class);
        $this->app->singletonIf(VehicleInspectionGate::class, DefaultVehicleInspectionGate::class);
        $this->app->singleton(PickListFactory::class, RealPickListFactory::class);
        $this->app->singleton(DispatchGateway::class, RealDispatchGateway::class);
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
        Gate::policy(Investigation::class, CountPolicy::class);
        Gate::policy(AdjustmentRequest::class, CountPolicy::class);
        Gate::policy(QuarantineCase::class, WarehouseStructurePolicy::class);
        Gate::policy(DestructionCertificate::class, WarehouseStructurePolicy::class);
        Gate::policy(HousekeepingLog::class, WarehouseStructurePolicy::class);
        Gate::policy(PickList::class, WarehouseStructurePolicy::class);
        Gate::policy(DispatchSheet::class, WarehouseStructurePolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $registry = $this->app->make(ImportRegistryContract::class);
            $registry->register($this->app->make(LocationsImportDefinition::class));
            $registry->register($this->app->make(OpeningStockImportDefinition::class));
        }
    }
}
