<?php

namespace App\Modules\Core;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Services\AuthService;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\PasswordPolicy;
use App\Modules\Core\Services\TotpService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BranchContext::class, function ($app): BranchContext {
            return new BranchContext($app['session.store']);
        });

        $this->app->alias(BranchContext::class, BranchContextContract::class);
        $this->app->singleton(TotpService::class);
        $this->app->singleton(AuthService::class);
    }

    public function boot(): void
    {
        Password::defaults(static fn (): Password => PasswordPolicy::rule());
    }
}
