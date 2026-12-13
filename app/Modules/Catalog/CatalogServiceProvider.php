<?php

namespace App\Modules\Catalog;

use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Catalog\Contracts\PromotionApplier;
use App\Modules\Catalog\Contracts\SupplierInvoiceCalculatorContract;
use App\Modules\Catalog\Services\DepositResolver;
use App\Modules\Catalog\Services\LandedCostCalculator;
use App\Modules\Catalog\Services\NoOpPromotionApplier;
use App\Modules\Catalog\Services\PriceResolver;
use App\Modules\Catalog\Services\SupplierInvoiceCalculator;
use Illuminate\Support\ServiceProvider;

class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PromotionApplier::class, NoOpPromotionApplier::class);
        $this->app->singleton(LandedCostCalculator::class);
        $this->app->alias(LandedCostCalculator::class, LandedCostCalculatorContract::class);
        $this->app->singleton(SupplierInvoiceCalculator::class);
        $this->app->alias(SupplierInvoiceCalculator::class, SupplierInvoiceCalculatorContract::class);
        $this->app->bind(PriceResolver::class);
        $this->app->alias(PriceResolver::class, PriceResolverContract::class);
        $this->app->singleton(DepositResolver::class);
        $this->app->alias(DepositResolver::class, DepositResolverContract::class);
    }

    public function boot(): void
    {
        //
    }
}
