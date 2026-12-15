<?php

namespace App\Modules\Van;

use App\Modules\Van\Models\CreditSaleDeclaration;
use App\Modules\Van\Models\DeliveryOrder;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripBreakage;
use App\Modules\Van\Models\TripExpense;
use App\Modules\Van\Models\TripIncident;
use App\Modules\Van\Models\TripSettlement;
use App\Modules\Van\Policies\VanPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class VanServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Trip::class, VanPolicy::class);
        Gate::policy(TripBreakage::class, VanPolicy::class);
        Gate::policy(TripExpense::class, VanPolicy::class);
        Gate::policy(TripIncident::class, VanPolicy::class);
        Gate::policy(TripSettlement::class, VanPolicy::class);
        Gate::policy(CreditSaleDeclaration::class, VanPolicy::class);
        Gate::policy(DeliveryOrder::class, VanPolicy::class);
    }
}
