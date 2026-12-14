<?php

namespace App\Modules\Receiving;

use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Models\ChecklistRun;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Policies\ChecklistPolicy;
use App\Modules\Receiving\Services\ChecklistService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ReceivingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChecklistService::class);
        $this->app->alias(ChecklistService::class, ChecklistServiceContract::class);
    }

    public function boot(): void
    {
        Gate::policy(ChecklistTemplate::class, ChecklistPolicy::class);
        Gate::policy(ChecklistRun::class, ChecklistPolicy::class);
    }
}
