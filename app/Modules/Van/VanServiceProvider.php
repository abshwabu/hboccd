<?php

namespace App\Modules\Van;

use App\Modules\Van\Contracts\LoadSuggesterContract;
use App\Modules\Van\Contracts\VanSettlementServiceContract;
use App\Modules\Van\Contracts\VanTripServiceContract;
use App\Modules\Van\Listeners\SyncOpeningLoadOnVanLoadReleased;
use App\Modules\Van\Models\CreditSaleDeclaration;
use App\Modules\Van\Models\DeliveryOrder;
use App\Modules\Van\Models\ShortageRecovery;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripBankDeposit;
use App\Modules\Van\Models\TripBreakage;
use App\Modules\Van\Models\TripExpense;
use App\Modules\Van\Models\TripFieldNote;
use App\Modules\Van\Models\TripIncident;
use App\Modules\Van\Models\TripSettlement;
use App\Modules\Van\Models\TripTransfer;
use App\Modules\Van\Policies\VanPolicy;
use App\Modules\Van\Services\LoadSuggester;
use App\Modules\Van\Services\VanSettlementService;
use App\Modules\Van\Services\VanTripService;
use App\Modules\Warehouse\Events\VanLoadReleased;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class VanServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoadSuggester::class);
        $this->app->alias(LoadSuggester::class, LoadSuggesterContract::class);

        $this->app->singleton(VanTripService::class);
        $this->app->alias(VanTripService::class, VanTripServiceContract::class);

        $this->app->singleton(VanSettlementService::class);
        $this->app->alias(VanSettlementService::class, VanSettlementServiceContract::class);
    }

    public function boot(): void
    {
        Gate::policy(Trip::class, VanPolicy::class);
        Gate::policy(TripBreakage::class, VanPolicy::class);
        Gate::policy(TripExpense::class, VanPolicy::class);
        Gate::policy(TripIncident::class, VanPolicy::class);
        Gate::policy(TripSettlement::class, VanPolicy::class);
        Gate::policy(ShortageRecovery::class, VanPolicy::class);
        Gate::policy(CreditSaleDeclaration::class, VanPolicy::class);
        Gate::policy(DeliveryOrder::class, VanPolicy::class);
        Gate::policy(TripTransfer::class, VanPolicy::class);
        Gate::policy(TripBankDeposit::class, VanPolicy::class);
        Gate::policy(TripFieldNote::class, VanPolicy::class);

        Event::listen(VanLoadReleased::class, SyncOpeningLoadOnVanLoadReleased::class);

        $this->loadRoutesFrom(__DIR__.'/Routes/api.php');
    }
}
