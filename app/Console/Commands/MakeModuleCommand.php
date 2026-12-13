<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class MakeModuleCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:module
        {name : The PascalCase name of the module}
        {--force : Overwrite existing module files}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Scaffold a new modular monolith module under app/Modules';

    public function __construct(protected Filesystem $files)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = Str::studly(trim($this->argument('name')));

        if ($name === '' || ! preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
            $this->components->error('Module name must be a valid PascalCase identifier (e.g. Inventory).');

            return self::FAILURE;
        }

        $basePath = config('modules.path', app_path('Modules'));
        $basePath = is_string($basePath) && $basePath !== '' ? $basePath : app_path('Modules');
        $modulePath = rtrim($basePath, '/').'/'.$name;

        $force = (bool) $this->option('force');

        if ($this->files->isDirectory($modulePath) && ! $force) {
            $this->components->error("Module [{$name}] already exists at {$modulePath}. Pass --force to overwrite.");

            return self::FAILURE;
        }

        $directories = [
            $modulePath,
            "{$modulePath}/Database/Migrations",
            "{$modulePath}/Database/Seeders",
            "{$modulePath}/Tests",
        ];

        foreach ($directories as $directory) {
            $this->files->ensureDirectoryExists($directory);
        }

        $files = [
            "{$modulePath}/{$name}ServiceProvider.php" => $this->serviceProviderStub($name),
            "{$modulePath}/README.md" => $this->readmeStub($name),
            "{$modulePath}/routes.php" => $this->routesStub($name),
            "{$modulePath}/Database/Migrations/.gitkeep" => '',
            "{$modulePath}/Database/Seeders/.gitkeep" => '',
            "{$modulePath}/Tests/.gitkeep" => '',
        ];

        foreach ($files as $path => $contents) {
            $this->files->put($path, $contents);
        }

        $this->registerInModulesConfig($name);

        $this->components->info("Module [{$name}] scaffolded and registered at {$modulePath}.");

        return self::SUCCESS;
    }

    protected function registerInModulesConfig(string $name): void
    {
        $configPath = config('modules.config_path', config_path('modules.php'));

        if (! is_string($configPath) || ! $this->files->isFile($configPath)) {
            return;
        }

        $contents = $this->files->get($configPath);

        if (preg_match("/['\"]".preg_quote($name, '/')."['\"]/", $contents) === 1) {
            return;
        }

        $updated = preg_replace(
            "/('enabled'\s*=>\s*\[.*?)(\n\s*\],)/s",
            "$1\n        '{$name}',$2",
            $contents,
            1,
        );

        if (is_string($updated) && $updated !== $contents) {
            $this->files->put($configPath, $updated);
        }
    }

    protected function serviceProviderStub(string $name): string
    {
        return <<<PHP
<?php

namespace App\\Modules\\{$name};

use Illuminate\\Support\\ServiceProvider;

class {$name}ServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        //
    }
}

PHP;
    }

    protected function readmeStub(string $name): string
    {
        return <<<MARKDOWN
# {$name} Module

## Responsibility

Owns the {$name} domain within Haji Buno OCCD ERP.

## Structure

- `{$name}ServiceProvider.php` — Module bindings and event listeners.
- `routes.php` — Module HTTP routes (loaded by `App\\Providers\\ModuleServiceProvider`).
- `Database/Migrations/` — Module database migrations.
- `Database/Seeders/` — Module database seeders.
- `Tests/` — Module Pest tests.

## Cross-Module Communication

Other modules may interact with `{$name}` only through classes under `Contracts/`, `DTOs/`, and `Events/`.

MARKDOWN;
    }

    protected function routesStub(string $name): string
    {
        return <<<PHP
<?php

// Routes for the {$name} module.

PHP;
    }
}
