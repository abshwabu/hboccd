<?php

namespace App\Modules\Reporting;

use App\Modules\Reporting\Console\RunScheduledReportsCommand;
use App\Modules\Reporting\Contracts\OwnerDashboardContract;
use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\Contracts\ReportSubscriptionServiceContract;
use App\Modules\Reporting\Reports\ControlReportCatalogue;
use App\Modules\Reporting\Reports\CreditReportCatalogue;
use App\Modules\Reporting\Reports\EmptiesReportCatalogue;
use App\Modules\Reporting\Reports\FinanceReportCatalogue;
use App\Modules\Reporting\Reports\HrAndFleetReportCatalogue;
use App\Modules\Reporting\Reports\OperationsReportCatalogue;
use App\Modules\Reporting\Reports\SalesReportCatalogue;
use App\Modules\Reporting\Services\OwnerDashboardService;
use App\Modules\Reporting\Services\ReportRegistry;
use App\Modules\Reporting\Services\ReportRunner;
use App\Modules\Reporting\Services\ReportSubscriptionService;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReportRegistry::class);
        $this->app->alias(ReportRegistry::class, ReportRegistryContract::class);

        $this->app->singleton(ReportRunner::class);
        $this->app->alias(ReportRunner::class, ReportRunnerContract::class);

        $this->app->singleton(OwnerDashboardService::class);
        $this->app->alias(OwnerDashboardService::class, OwnerDashboardContract::class);

        $this->app->singleton(ReportSubscriptionService::class);
        $this->app->alias(ReportSubscriptionService::class, ReportSubscriptionServiceContract::class);
    }

    public function boot(): void
    {
        /** @var ReportRegistryContract $registry */
        $registry = $this->app->make(ReportRegistryContract::class);

        OperationsReportCatalogue::register($registry);
        SalesReportCatalogue::register($registry);
        CreditReportCatalogue::register($registry);
        EmptiesReportCatalogue::register($registry);
        FinanceReportCatalogue::register($registry);
        HrAndFleetReportCatalogue::register($registry);
        ControlReportCatalogue::register($registry);

        if ($this->app->runningInConsole()) {
            $this->commands([RunScheduledReportsCommand::class]);
        }
    }
}
