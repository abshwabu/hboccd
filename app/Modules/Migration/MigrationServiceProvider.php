<?php

namespace App\Modules\Migration;

use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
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
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'migration');
    }
}
