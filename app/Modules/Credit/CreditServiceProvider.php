<?php

namespace App\Modules\Credit;

use App\Modules\Credit\Console\Commands\CreditEvaluateCommand;
use App\Modules\Credit\Contracts\CollectionServiceContract;
use App\Modules\Credit\Contracts\CreditControlServiceContract;
use App\Modules\Credit\Contracts\PrepaidLedgerServiceContract;
use App\Modules\Credit\Models\Cheque;
use App\Modules\Credit\Models\CreditException;
use App\Modules\Credit\Models\CustomerPrepaidEntry;
use App\Modules\Credit\Policies\CreditPolicy;
use App\Modules\Credit\Services\CollectionService;
use App\Modules\Credit\Services\CreditControlService;
use App\Modules\Credit\Services\EnrichedCreditPolicy;
use App\Modules\Credit\Services\PrepaidLedgerService;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CreditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CreditControlService::class);
        $this->app->alias(CreditControlService::class, CreditControlServiceContract::class);

        $this->app->singleton(CollectionService::class);
        $this->app->alias(CollectionService::class, CollectionServiceContract::class);

        $this->app->singleton(PrepaidLedgerService::class);
        $this->app->alias(PrepaidLedgerService::class, PrepaidLedgerServiceContract::class);

        $this->app->singleton(EnrichedCreditPolicy::class);
        $this->app->singleton(CreditPolicyContract::class, EnrichedCreditPolicy::class);
    }

    public function boot(): void
    {
        Gate::policy(CreditException::class, CreditPolicy::class);
        Gate::policy(Cheque::class, CreditPolicy::class);
        Gate::policy(CustomerPrepaidEntry::class, CreditPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                CreditEvaluateCommand::class,
            ]);
        }
    }
}
