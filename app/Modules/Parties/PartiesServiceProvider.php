<?php

namespace App\Modules\Parties;

use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Parties\Contracts\CustomerAccountServiceContract;
use App\Modules\Parties\Imports\BanksAndAccountsImportDefinition;
use App\Modules\Parties\Imports\CustomersImportDefinition;
use App\Modules\Parties\Imports\ReasonCodesImportDefinition;
use App\Modules\Parties\Imports\RoutesImportDefinition;
use App\Modules\Parties\Imports\SuppliersImportDefinition;
use App\Modules\Parties\Models\Bank;
use App\Modules\Parties\Models\BankAccount;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Outlet;
use App\Modules\Parties\Models\ReasonCode;
use App\Modules\Parties\Models\Route;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Policies\BankPolicy;
use App\Modules\Parties\Policies\CustomerPolicy;
use App\Modules\Parties\Policies\ReasonCodePolicy;
use App\Modules\Parties\Policies\RoutePolicy;
use App\Modules\Parties\Policies\SupplierPolicy;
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
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(Bank::class, BankPolicy::class);
        Gate::policy(BankAccount::class, BankPolicy::class);
        Gate::policy(Route::class, RoutePolicy::class);
        Gate::policy(Outlet::class, RoutePolicy::class);
        Gate::policy(ReasonCode::class, ReasonCodePolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $registry = $this->app->make(ImportRegistryContract::class);
            $registry->register($this->app->make(CustomersImportDefinition::class));
            $registry->register($this->app->make(SuppliersImportDefinition::class));
            $registry->register($this->app->make(BanksAndAccountsImportDefinition::class));
            $registry->register($this->app->make(RoutesImportDefinition::class));
            $registry->register($this->app->make(ReasonCodesImportDefinition::class));
        }
    }
}
