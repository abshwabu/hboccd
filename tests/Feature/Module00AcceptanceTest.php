<?php

use App\Models\User;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;

it('boots every enabled module service provider cleanly', function (): void {
    /** @var list<string> $enabled */
    $enabled = config('modules.enabled', []);

    expect($enabled)->toHaveCount(16);

    foreach ($enabled as $module) {
        $providerClass = "App\\Modules\\{$module}\\{$module}ServiceProvider";
        $provider = app()->getProvider($providerClass);

        expect($provider)->toBeInstanceOf(ServiceProvider::class)
            ->and($provider)->toBeInstanceOf($providerClass)
            ->and(app()->getLoadedProviders())->toHaveKey($providerClass);
    }
});

it('auto-registers a newly scaffolded module in modules config without manual edits elsewhere', function (): void {
    $files = new Filesystem;
    $tempDir = storage_path('framework/testing/acceptance-modules-'.uniqid());
    $tempConfig = "{$tempDir}/modules.php";

    $files->ensureDirectoryExists($tempDir);
    $files->copy(config_path('modules.php'), $tempConfig);

    config()->set('modules.path', $tempDir);
    config()->set('modules.config_path', $tempConfig);

    try {
        $this->artisan('make:module', ['name' => 'Compliance'])
            ->assertSuccessful();

        /** @var array{enabled: list<string>} $reloaded */
        $reloaded = require $tempConfig;

        expect($reloaded['enabled'])->toContain('Compliance')
            ->and(is_file("{$tempDir}/Compliance/ComplianceServiceProvider.php"))->toBeTrue();
    } finally {
        $files->deleteDirectory($tempDir);
    }
});

it('loads both /admin and /field shells cleanly', function (): void {
    $this->withoutVite();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/admin')
        ->assertOk()
        ->assertSee('Haji Buno OCCD ERP');

    $this->get('/field')
        ->assertOk()
        ->assertSee('id="field-app"', false);
});
