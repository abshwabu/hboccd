# Architectural Decisions & Assumptions

## 2026-12-13 — Module 00, Task 1: Application Setup

1. **Laravel & PHP Version Alignment**
   - `composer.json` requires `php: ^8.3` and installs `laravel/framework: ^13.17`.
   - The development Docker image (`docker/php/Dockerfile`) targets `php:8.3-fpm` as specified, while the local host environment runs PHP 8.5.9.
   - In `config/database.php`, the MySQL SSL CA option resolves `Pdo\Mysql::ATTR_SSL_CA` when defined (PHP 8.4+) and falls back to `PDO::MYSQL_ATTR_SSL_CA` on PHP 8.3 so both runtimes operate without errors or deprecation warnings.

2. **Package Versions**
   - `filament/filament` v3.3.x (v3 explicitly requested; v3.3.62 supports Laravel 13).
   - `spatie/laravel-permission` v8.x, `laravel/sanctum` v4.x, `brick/math` v1.x, `brick/money` v0.15.x, `barryvdh/laravel-dompdf` v3.x, `maatwebsite/excel` v4.x.
   - Dev tooling: `pestphp/pest` v4.x (with `pest-plugin-laravel` and `pest-plugin-arch`), `larastan/larastan` v3.x (configured at level 6), `laravel/pint` v1.x.

3. **Telescope Local-Only Registration**
   - `laravel/telescope` is installed in `require-dev` only, added to `extra.laravel.dont-discover` in `composer.json`, and conditionally registered in `App\Providers\AppServiceProvider::register()` only when `app()->environment('local')` and `Laravel\Telescope\TelescopeServiceProvider` exists.

4. **Database, Queue, Cache & Timezone Defaults**
   - Application timezone is `Africa/Addis_Ababa` and locale is `en` (`config/app.php` and `.env.example`).
   - Default database connection is `mysql` (`utf8mb4` / `utf8mb4_unicode_ci`, `strict => true`), and the MySQL 8 container runs with `--default-time-zone=+03:00`.
   - Queue driver defaults to `database` with `after_commit => true` to align with post-commit event/job dispatching. Cache store defaults to `database`.
   - Automated tests in `phpunit.xml` use SQLite `:memory:`, `QUEUE_CONNECTION=sync`, and `CACHE_STORE=array` for fast, isolated execution without requiring a live MySQL instance.

5. **Scheduler & Health Check**
   - Health endpoint `/up` is enabled in `bootstrap/app.php`.
   - Baseline maintenance tasks (`queue:prune-batches`, `sanctum:prune-expired`, `model:prune`, and local-only `telescope:prune`) are registered in `routes/console.php`.

## 2026-12-13 — Module 00, Task 2: Module Skeleton

1. **Module Loading & Ordering**
   - `config/modules.php` defines the ordered list of all 16 enabled modules (`Core`, `Catalog`, `Parties`, `Warehouse`, `Purchasing`, `Receiving`, `Empties`, `Sales`, `Van`, `Credit`, `Finance`, `Hr`, `Fleet`, `Reporting`, `Documents`, `Migration`) and uses `dirname(__DIR__).'/app/Modules'` for `path` so the config file can also be required directly by Pest architecture tests before the Laravel container boots.
   - `App\Providers\ModuleServiceProvider` registers each module's `<Module>ServiceProvider`, loads `Database/Migrations`, `routes.php`, and `Resources/views` (namespaced as lowercase module name), and hooks into `Filament\Panel::configureUsing()` to automatically discover Filament Resources, Pages, and Widgets under `app/Modules/<Module>/Filament` for any configured panel.

2. **Test Suite Integration**
   - `phpunit.xml` includes `tests/Arch` (`Arch` testsuite) and `app/Modules/*/Tests` (`Modules` testsuite), and `tests/Pest.php` binds `Tests\TestCase` and `RefreshDatabase` to module test directories.
   - `tests/Arch/ModuleBoundariesTest.php` enforces that no module may import another module's `Models` or `Services` namespaces; cross-module interaction is permitted via `Contracts`, `DTOs`, and `Events`.
