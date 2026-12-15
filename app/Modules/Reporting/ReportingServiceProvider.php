<?php

namespace App\Modules\Reporting;

use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\Services\ReportRegistry;
use App\Modules\Reporting\Services\ReportRunner;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReportRegistry::class);
        $this->app->alias(ReportRegistry::class, ReportRegistryContract::class);

        $this->app->singleton(ReportRunner::class);
        $this->app->alias(ReportRunner::class, ReportRunnerContract::class);
    }

    public function boot(): void
    {
        //
    }
}
