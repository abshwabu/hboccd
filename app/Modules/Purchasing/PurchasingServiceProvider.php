<?php

namespace App\Modules\Purchasing;

use App\Modules\Purchasing\Contracts\ClaimServiceContract;
use App\Modules\Purchasing\Contracts\GoodsReceivedLookup;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Contracts\ReplenishmentPromotionProvider;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Contracts\SupplierPaymentServiceContract;
use App\Modules\Purchasing\Contracts\ThreeWayMatcherContract;
use App\Modules\Purchasing\Models\Claim;
use App\Modules\Purchasing\Models\CreditNote;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Purchasing\Policies\PurchaseOrderPolicy;
use App\Modules\Purchasing\Policies\SupplierInvoicePolicy;
use App\Modules\Purchasing\Services\ClaimService;
use App\Modules\Purchasing\Services\NoOpReplenishmentPromotionProvider;
use App\Modules\Purchasing\Services\NullGoodsReceivedLookup;
use App\Modules\Purchasing\Services\PurchaseOrderService;
use App\Modules\Purchasing\Services\ReplenishmentSuggester;
use App\Modules\Purchasing\Services\SupplierInvoiceService;
use App\Modules\Purchasing\Services\SupplierPaymentService;
use App\Modules\Purchasing\Services\ThreeWayMatcher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class PurchasingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReplenishmentPromotionProvider::class, NoOpReplenishmentPromotionProvider::class);
        $this->app->bind(ReplenishmentSuggester::class);
        $this->app->alias(ReplenishmentSuggester::class, ReplenishmentSuggesterContract::class);
        $this->app->singleton(PurchaseOrderService::class);
        $this->app->alias(PurchaseOrderService::class, PurchaseOrderServiceContract::class);
        $this->app->singleton(GoodsReceivedLookup::class, NullGoodsReceivedLookup::class);
        $this->app->bind(ThreeWayMatcher::class);
        $this->app->alias(ThreeWayMatcher::class, ThreeWayMatcherContract::class);
        $this->app->singleton(ClaimService::class);
        $this->app->alias(ClaimService::class, ClaimServiceContract::class);
        $this->app->bind(SupplierInvoiceService::class);
        $this->app->alias(SupplierInvoiceService::class, SupplierInvoiceServiceContract::class);
        $this->app->singleton(SupplierPaymentService::class);
        $this->app->alias(SupplierPaymentService::class, SupplierPaymentServiceContract::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'purchasing');
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
        Gate::policy(SupplierInvoice::class, SupplierInvoicePolicy::class);
        Gate::policy(Claim::class, SupplierInvoicePolicy::class);
        Gate::policy(CreditNote::class, SupplierInvoicePolicy::class);
        Gate::policy(SupplierPayment::class, SupplierInvoicePolicy::class);
    }
}
