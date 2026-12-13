<?php

namespace App\Modules\Catalog;

use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Catalog\Contracts\PromotionApplier;
use App\Modules\Catalog\Contracts\SupplierInvoiceCalculatorContract;
use App\Modules\Catalog\Imports\PriceComponentsImportDefinition;
use App\Modules\Catalog\Imports\PriceListsImportDefinition;
use App\Modules\Catalog\Imports\ProductsImportDefinition;
use App\Modules\Catalog\Imports\ReturnablesImportDefinition;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ReturnableItem;
use App\Modules\Catalog\Policies\CatalogResourcePolicy;
use App\Modules\Catalog\Policies\PriceCatalogPolicy;
use App\Modules\Catalog\Services\DepositResolver;
use App\Modules\Catalog\Services\LandedCostCalculator;
use App\Modules\Catalog\Services\NoOpPromotionApplier;
use App\Modules\Catalog\Services\PriceApprovalService;
use App\Modules\Catalog\Services\PriceResolver;
use App\Modules\Catalog\Services\SupplierInvoiceCalculator;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use Illuminate\Support\Facades\Gate;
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
        $this->app->singleton(PriceApprovalService::class);
    }

    public function boot(): void
    {
        Gate::policy(Product::class, CatalogResourcePolicy::class);
        Gate::policy(ProductCategory::class, CatalogResourcePolicy::class);
        Gate::policy(ReturnableItem::class, CatalogResourcePolicy::class);
        Gate::policy(PriceComponent::class, PriceCatalogPolicy::class);
        Gate::policy(PriceList::class, PriceCatalogPolicy::class);

        if ($this->app->bound(ImportRegistryContract::class)) {
            $registry = $this->app->make(ImportRegistryContract::class);
            $registry->register($this->app->make(ProductsImportDefinition::class));
            $registry->register($this->app->make(PriceComponentsImportDefinition::class));
            $registry->register($this->app->make(PriceListsImportDefinition::class));
            $registry->register($this->app->make(ReturnablesImportDefinition::class));
        }
    }
}
