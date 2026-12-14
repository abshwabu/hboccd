<?php

namespace App\Modules\Purchasing;

use App\Modules\Purchasing\Contracts\ReplenishmentPromotionProvider;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\Services\NoOpReplenishmentPromotionProvider;
use App\Modules\Purchasing\Services\ReplenishmentSuggester;
use Illuminate\Support\ServiceProvider;

class PurchasingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReplenishmentPromotionProvider::class, NoOpReplenishmentPromotionProvider::class);
        $this->app->bind(ReplenishmentSuggester::class);
        $this->app->alias(ReplenishmentSuggester::class, ReplenishmentSuggesterContract::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'purchasing');
    }
}
