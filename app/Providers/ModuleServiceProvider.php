<?php

namespace App\Providers;

use Filament\Panel;
use Illuminate\Support\ServiceProvider;

class ModuleServiceProvider extends ServiceProvider
{
    /**
     * Register enabled module service providers in configured order.
     */
    public function register(): void
    {
        $modules = $this->enabledModules();

        foreach ($modules as $module) {
            $providerClass = "App\\Modules\\{$module}\\{$module}ServiceProvider";

            if (class_exists($providerClass)) {
                $this->app->register($providerClass);
            }
        }

        $this->registerFilamentDiscovery($modules);
    }

    /**
     * Bootstrap module migrations, routes, views, and Filament resource discovery.
     */
    public function boot(): void
    {
        $modules = $this->enabledModules();

        foreach ($modules as $module) {
            $modulePath = $this->modulePath($module);

            $migrationsPath = $modulePath.'/Database/Migrations';
            if (is_dir($migrationsPath)) {
                $this->loadMigrationsFrom($migrationsPath);
            }

            $routesPath = $modulePath.'/routes.php';
            if (is_file($routesPath)) {
                $this->loadRoutesFrom($routesPath);
            }

            $viewsPath = $modulePath.'/Resources/views';
            if (is_dir($viewsPath)) {
                $this->loadViewsFrom($viewsPath, strtolower($module));
            }
        }
    }

    /**
     * @param  list<string>  $modules
     */
    protected function registerFilamentDiscovery(array $modules): void
    {
        if (! class_exists(Panel::class)) {
            return;
        }

        Panel::configureUsing(function (Panel $panel) use ($modules): void {
            foreach ($modules as $module) {
                $filamentPath = $this->modulePath($module).'/Filament';

                if (! is_dir($filamentPath)) {
                    continue;
                }

                $filamentNamespace = "App\\Modules\\{$module}\\Filament";

                $panel
                    ->discoverResources(in: $filamentPath, for: $filamentNamespace)
                    ->discoverPages(in: $filamentPath, for: $filamentNamespace)
                    ->discoverWidgets(in: $filamentPath, for: $filamentNamespace);
            }
        });
    }

    /**
     * @return list<string>
     */
    protected function enabledModules(): array
    {
        /** @var array<int|string, mixed> $configured */
        $configured = config('modules.enabled', []);

        return array_values(array_filter(
            $configured,
            static fn (mixed $module): bool => is_string($module) && $module !== '',
        ));
    }

    protected function modulePath(string $module): string
    {
        $basePath = config('modules.path', app_path('Modules'));
        $basePath = is_string($basePath) && $basePath !== '' ? $basePath : app_path('Modules');

        return rtrim($basePath, '/').'/'.$module;
    }
}
