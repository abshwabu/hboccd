<?php

namespace App\Modules\Sales;

use App\Modules\Sales\Contracts\CollectorGuard;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use App\Modules\Sales\Contracts\DayClosingServiceContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Contracts\PickListFactory;
use App\Modules\Sales\Contracts\PromotionApplier;
use App\Modules\Sales\Models\DayClosing;
use App\Modules\Sales\Models\GatePass;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\QueueTicket;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Policies\SalesPolicy;
use App\Modules\Sales\Services\CreditPolicy;
use App\Modules\Sales\Services\DayClosingService;
use App\Modules\Sales\Services\DefaultCollectorGuard;
use App\Modules\Sales\Services\DefaultPickListFactory;
use App\Modules\Sales\Services\DepotSalesService;
use App\Modules\Sales\Services\NullPromotionApplier;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NullPromotionApplier::class);
        $this->app->singleton(PromotionApplier::class, NullPromotionApplier::class);

        $this->app->singleton(DefaultPickListFactory::class);
        $this->app->singletonIf(PickListFactory::class, DefaultPickListFactory::class);

        $this->app->singleton(DefaultCollectorGuard::class);
        $this->app->singleton(CollectorGuard::class, DefaultCollectorGuard::class);

        $this->app->singleton(CreditPolicy::class);
        $this->app->alias(CreditPolicy::class, CreditPolicyContract::class);

        $this->app->singleton(DepotSalesService::class);
        $this->app->alias(DepotSalesService::class, DepotSalesServiceContract::class);

        $this->app->singleton(DayClosingService::class);
        $this->app->alias(DayClosingService::class, DayClosingServiceContract::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'sales');
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        Gate::policy(QueueTicket::class, SalesPolicy::class);
        Gate::policy(SalesOrder::class, SalesPolicy::class);
        Gate::policy(SalesInvoice::class, SalesPolicy::class);
        Gate::policy(Payment::class, SalesPolicy::class);
        Gate::policy(GatePass::class, SalesPolicy::class);
        Gate::policy(DayClosing::class, SalesPolicy::class);
    }
}
