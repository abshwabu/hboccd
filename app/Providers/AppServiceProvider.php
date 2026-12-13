<?php

namespace App\Providers;

use App\Field\Handlers\PingCommandHandler;
use App\Field\Services\FieldCommandRegistry;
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
        //
    }
}
