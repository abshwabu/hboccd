<?php

namespace App\Modules\Credit;

use App\Modules\Credit\Console\Commands\CreditEvaluateCommand;
use App\Modules\Credit\Contracts\CreditControlServiceContract;
use App\Modules\Credit\Models\CreditException;
use App\Modules\Credit\Policies\CreditPolicy;
use App\Modules\Credit\Services\CreditControlService;
use App\Modules\Credit\Services\EnrichedCreditPolicy;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CreditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CreditControlService::class);
        $this->app->alias(CreditControlService::class, CreditControlServiceContract::class);

        $this->app->singleton(EnrichedCreditPolicy::class);
        $this->app->singleton(CreditPolicyContract::class, EnrichedCreditPolicy::class);
    }

    public function boot(): void
    {
        Gate::policy(CreditException::class, CreditPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                CreditEvaluateCommand::class,
            ]);
        }
    }
}
