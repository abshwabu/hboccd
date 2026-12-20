<?php

namespace App\Modules\Migration;

use App\Modules\Migration\Console\CutoverCheckCommand;
use App\Modules\Migration\Console\CutoverFreezeCommand;
use App\Modules\Migration\Console\CutoverOpenCommand;
use App\Modules\Migration\Console\RunDataQualityGatesCommand;
use App\Modules\Migration\Contracts\CutoverServiceContract;
use App\Modules\Migration\Contracts\DataQualityGateContract;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Migration\Imports\OpeningBankCashBalancesImportDefinition;
use App\Modules\Migration\Imports\OpeningCustomerInvoicesImportDefinition;
use App\Modules\Migration\Imports\OpeningCustomerPrepaidImportDefinition;
use App\Modules\Migration\Imports\OpeningEmployeeLoansImportDefinition;
use App\Modules\Migration\Imports\OpeningEmptiesBalancesImportDefinition;
use App\Modules\Migration\Imports\OpeningFixedAssetsImportDefinition;
use App\Modules\Migration\Imports\OpeningSupplierBalancesImportDefinition;
use App\Modules\Migration\Imports\OpeningSupplierClaimsImportDefinition;
use App\Modules\Migration\Imports\OpeningTrialBalanceImportDefinition;
use App\Modules\Migration\Services\CutoverService;
use App\Modules\Migration\Services\DataQualityGateService;
use App\Modules\Migration\Services\ImportRegistry;
use App\Modules\Migration\Services\ImportRunnerService;
use App\Modules\Migration\Services\SpreadsheetReader;
use Illuminate\Support\ServiceProvider;

class MigrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ImportRegistry::class);
        $this->app->alias(ImportRegistry::class, ImportRegistryContract::class);
        $this->app->singleton(SpreadsheetReader::class);
        $this->app->singleton(ImportRunnerService::class);
        $this->app->alias(ImportRunnerService::class, ImportRunnerContract::class);
        $this->app->singleton(DataQualityGateService::class);
        $this->app->alias(DataQualityGateService::class, DataQualityGateContract::class);
        $this->app->singleton(CutoverService::class);
        $this->app->alias(CutoverService::class, CutoverServiceContract::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'migration');

        /** @var ImportRegistryContract $registry */
        $registry = $this->app->make(ImportRegistryContract::class);
        $registry->register(new OpeningCustomerInvoicesImportDefinition);
        $registry->register(new OpeningCustomerPrepaidImportDefinition);
        $registry->register(new OpeningEmptiesBalancesImportDefinition);
        $registry->register(new OpeningSupplierBalancesImportDefinition);
        $registry->register(new OpeningSupplierClaimsImportDefinition);
        $registry->register(new OpeningBankCashBalancesImportDefinition);
        $registry->register(new OpeningEmployeeLoansImportDefinition);
        $registry->register(new OpeningFixedAssetsImportDefinition);
        $registry->register(new OpeningTrialBalanceImportDefinition);

        if ($this->app->runningInConsole()) {
            $this->commands([
                RunDataQualityGatesCommand::class,
                CutoverCheckCommand::class,
                CutoverFreezeCommand::class,
                CutoverOpenCommand::class,
            ]);
        }
    }
}
