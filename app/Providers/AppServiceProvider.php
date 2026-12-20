<?php

namespace App\Providers;

use App\Field\Handlers\PingCommandHandler;
use App\Field\Services\FieldCommandRegistry;
use App\Support\Contracts\FileScannerContract;
use App\Support\Security\DefaultFileScanner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FieldCommandRegistry::class, function (): FieldCommandRegistry {
            $registry = new FieldCommandRegistry;
            $registry->register('ping', new PingCommandHandler);

            return $registry;
        });

        $this->app->singleton(FileScannerContract::class, DefaultFileScanner::class);

        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', static function (Request $request): Limit {
            $key = strtolower((string) $request->input('email', '')).'|'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('api', static function (Request $request): Limit {
            return Limit::perMinute(60)->by((string) ($request->user()?->id ?: $request->ip()));
        });
    }
}
