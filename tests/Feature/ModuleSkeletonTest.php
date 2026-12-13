<?php

use Filament\Panel;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;

const EXPECTED_MODULES = [
    'Core',
    'Catalog',
    'Parties',
    'Warehouse',
    'Purchasing',
    'Receiving',
    'Empties',
    'Sales',
    'Van',
    'Credit',
    'Finance',
    'Hr',
    'Fleet',
    'Reporting',
    'Documents',
    'Migration',
];

it('lists all 16 modules in order in config/modules.php', function (): void {
    expect(config('modules.enabled'))->toBe(EXPECTED_MODULES);
});

it('has the complete directory and file structure for every module', function (): void {
    foreach (EXPECTED_MODULES as $module) {
        $base = app_path("Modules/{$module}");

        expect(is_file("{$base}/{$module}ServiceProvider.php"))->toBeTrue()
            ->and(is_file("{$base}/README.md"))->toBeTrue()
            ->and(is_file("{$base}/routes.php"))->toBeTrue()
            ->and(is_dir("{$base}/Database/Migrations"))->toBeTrue()
            ->and(is_dir("{$base}/Database/Seeders"))->toBeTrue()
            ->and(is_dir("{$base}/Tests"))->toBeTrue();
    }
});

it('registers every enabled module service provider via ModuleServiceProvider', function (): void {
    $loadedProviders = app()->getLoadedProviders();

    foreach (EXPECTED_MODULES as $module) {
        $providerClass = "App\\Modules\\{$module}\\{$module}ServiceProvider";

        expect($loadedProviders)->toHaveKey($providerClass);
    }
});

it('registers module migration paths with the migrator', function (): void {
    /** @var Migrator $migrator */
    $migrator = app('migrator');
    $paths = $migrator->paths();

    foreach (EXPECTED_MODULES as $module) {
        expect($paths)->toContain(app_path("Modules/{$module}/Database/Migrations"));
    }
});

it('discovers Filament directories under enabled modules when configuring a Panel', function (): void {
    $filamentDir = app_path('Modules/Core/Filament');
    $files = new Filesystem;
    $createdDir = false;

    if (! $files->isDirectory($filamentDir)) {
        $files->makeDirectory($filamentDir, 0755, true);
        $createdDir = true;
    }

    try {
        $panel = Panel::make()->id('test-discovery');

        expect($panel->getResourceDirectories())->toContain($filamentDir)
            ->and($panel->getResourceNamespaces())->toContain('App\\Modules\\Core\\Filament');
    } finally {
        if ($createdDir) {
            $files->deleteDirectory($filamentDir);
        }
    }
});

it('scaffolds a new module via make:module and respects existing directories', function (): void {
    $tempBase = storage_path('framework/testing/modules-'.uniqid());
    $files = new Filesystem;
    config()->set('modules.path', $tempBase);
    config()->set('modules.config_path', "{$tempBase}/modules.php");

    try {
        $this->artisan('make:module', ['name' => 'SampleDomain'])
            ->assertSuccessful();

        $modulePath = "{$tempBase}/SampleDomain";

        expect(is_file("{$modulePath}/SampleDomainServiceProvider.php"))->toBeTrue()
            ->and(is_file("{$modulePath}/README.md"))->toBeTrue()
            ->and(is_file("{$modulePath}/routes.php"))->toBeTrue()
            ->and(is_dir("{$modulePath}/Database/Migrations"))->toBeTrue()
            ->and(is_dir("{$modulePath}/Database/Seeders"))->toBeTrue()
            ->and(is_dir("{$modulePath}/Tests"))->toBeTrue();

        $this->artisan('make:module', ['name' => 'SampleDomain'])
            ->assertFailed();

        $this->artisan('make:module', ['name' => 'SampleDomain', '--force' => true])
            ->assertSuccessful();

        $this->artisan('make:module', ['name' => '123Invalid!'])
            ->assertFailed();
    } finally {
        $files->deleteDirectory($tempBase);
    }
});
