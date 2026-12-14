<?php

namespace App\Modules\Empties;

use App\Modules\Empties\Contracts\BottlerEmptiesRecorder;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesReceiptServiceContract;
use App\Modules\Empties\Contracts\EmptiesReconciliationServiceContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Empties\Models\EmptiesReceipt;
use App\Modules\Empties\Models\EmptiesReconciliationRun;
use App\Modules\Empties\Policies\EmptiesPolicy;
use App\Modules\Empties\Services\EmptiesLedgerService;
use App\Modules\Empties\Services\EmptiesReceiptService;
use App\Modules\Empties\Services\EmptiesReconciliationService;
use App\Modules\Empties\Services\EmptiesService;
use App\Modules\Empties\Services\NullBottlerEmptiesRecorder;
use App\Modules\Empties\Services\RealBottlerEmptiesRecorder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class EmptiesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(EmptiesLedgerService::class);
        $this->app->alias(EmptiesLedgerService::class, EmptiesLedgerServiceContract::class);

        $this->app->singleton(EmptiesReceiptService::class);
        $this->app->alias(EmptiesReceiptService::class, EmptiesReceiptServiceContract::class);

        $this->app->singleton(EmptiesService::class);
        $this->app->alias(EmptiesService::class, EmptiesServiceContract::class);

        $this->app->singleton(EmptiesReconciliationService::class);
        $this->app->alias(EmptiesReconciliationService::class, EmptiesReconciliationServiceContract::class);

        $this->app->singleton(NullBottlerEmptiesRecorder::class);
        $this->app->singleton(BottlerEmptiesRecorder::class, RealBottlerEmptiesRecorder::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'empties');
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        Gate::policy(EmptiesReceipt::class, EmptiesPolicy::class);
        Gate::policy(EmptiesReconciliationRun::class, EmptiesPolicy::class);
    }
}
