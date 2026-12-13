<?php

namespace App\Modules\Parties;

use App\Modules\Parties\Contracts\CustomerAccountServiceContract;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Policies\CustomerPolicy;
use App\Modules\Parties\Services\CustomerAccountService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class PartiesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CustomerAccountService::class);
        $this->app->alias(CustomerAccountService::class, CustomerAccountServiceContract::class);
    }

    public function boot(): void
    {
        Gate::policy(Customer::class, CustomerPolicy::class);
    }
}
