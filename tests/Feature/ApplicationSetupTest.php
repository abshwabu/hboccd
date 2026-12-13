<?php

use Barryvdh\DomPDF\Facade\Pdf;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Filament\FilamentServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Laravel\Telescope\TelescopeServiceProvider;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\PermissionServiceProvider;

it('exposes the /up health endpoint', function (): void {
    $this->get('/up')->assertOk();
});

it('configures timezone to Africa/Addis_Ababa and locale to English', function (): void {
    expect(config('app.timezone'))->toBe('Africa/Addis_Ababa')
        ->and(date_default_timezone_get())->toBe('Africa/Addis_Ababa')
        ->and(config('app.locale'))->toBe('en')
        ->and(config('app.fallback_locale'))->toBe('en');
});

it('configures MySQL 8 with utf8mb4 and strict mode', function (): void {
    expect(config('database.connections.mysql.charset'))->toBe('utf8mb4')
        ->and(config('database.connections.mysql.collation'))->toBe('utf8mb4_unicode_ci')
        ->and(config('database.connections.mysql.strict'))->toBeTrue();
});

it('configures database queue with after_commit and database cache defaults', function (): void {
    expect(config('queue.connections.database.driver'))->toBe('database')
        ->and(config('queue.connections.database.after_commit'))->toBeTrue()
        ->and(config('cache.stores.database.driver'))->toBe('database');

    $queueConfig = file_get_contents(config_path('queue.php'));
    $cacheConfig = file_get_contents(config_path('cache.php'));

    expect($queueConfig)->toContain("env('QUEUE_CONNECTION', 'database')")
        ->and($cacheConfig)->toContain("env('CACHE_STORE', 'database')");
});

it('registers scheduled tasks', function (): void {
    $schedule = app(Schedule::class);
    $events = $schedule->events();

    expect($events)->not->toBeEmpty();
});

it('does not register Telescope outside the local environment', function (): void {
    expect(app()->environment('testing'))->toBeTrue()
        ->and(app()->getLoadedProviders())->not->toHaveKey(TelescopeServiceProvider::class);

    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true, 512, JSON_THROW_ON_ERROR);

    expect($composer['extra']['laravel']['dont-discover'] ?? [])->toContain('laravel/telescope');
});

it('loads all required foundation packages', function (): void {
    expect(class_exists(FilamentServiceProvider::class))->toBeTrue()
        ->and(class_exists(PermissionServiceProvider::class))->toBeTrue()
        ->and(class_exists(Sanctum::class))->toBeTrue()
        ->and(class_exists(BigDecimal::class))->toBeTrue()
        ->and(class_exists(Money::class))->toBeTrue()
        ->and(class_exists(Pdf::class))->toBeTrue()
        ->and(class_exists(Excel::class))->toBeTrue();
});

it('runs core and package migrations cleanly', function (): void {
    expect(Schema::hasTable('users'))->toBeTrue()
        ->and(Schema::hasTable('cache'))->toBeTrue()
        ->and(Schema::hasTable('jobs'))->toBeTrue()
        ->and(Schema::hasTable('personal_access_tokens'))->toBeTrue()
        ->and(Schema::hasTable('roles'))->toBeTrue()
        ->and(Schema::hasTable('permissions'))->toBeTrue();
});

it('provides dev docker-compose services and Makefile targets', function (): void {
    $dockerCompose = (string) file_get_contents(base_path('docker-compose.yml'));
    $makefile = (string) file_get_contents(base_path('Makefile'));

    foreach (['php-fpm:', 'nginx:', 'mysql:', 'mailpit:', 'node:'] as $service) {
        expect($dockerCompose)->toContain($service);
    }

    foreach (['up:', 'down:', 'test:', 'lint:', 'fresh:'] as $target) {
        expect($makefile)->toContain($target);
    }
});
