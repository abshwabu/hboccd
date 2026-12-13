# Haji Buno OCCD ERP

Multi-branch ERP for an Official Coca-Cola Distributor in Ethiopia (branches: **Shashemene** and **Kofele**, fully separated data per branch; currency: **ETB**; locale: **`en`**; timezone: **`Africa/Addis_Ababa`**).

## Quick Setup (5 Commands)

```bash
cp .env.example .env
make up
docker compose exec php-fpm composer install
docker compose exec php-fpm php artisan key:generate
make fresh
```

Once running:
- **Back Office (Filament v3)**: `http://localhost:8000/admin`
- **Field PWA (Vue 3 + Dexie)**: `http://localhost:8000/field`
- **Health Check**: `http://localhost:8000/up`
- **Mailpit UI**: `http://localhost:8025`

## Stack

- **Runtime**: PHP 8.3+ (`php:8.3-fpm` in Docker), Laravel 13, MySQL 8 (`utf8mb4`, `+03:00`)
- **Back Office**: Filament v3 at `/admin`
- **Field PWA**: Vue 3 + Pinia + `vue-router` + Dexie + `vite-plugin-pwa` at `/field` (API `/api/field/v1` via Sanctum)
- **Core Packages**: `filament/filament` (v3), `spatie/laravel-permission`, `laravel/sanctum`, `brick/math`, `brick/money`, `barryvdh/laravel-dompdf`, `maatwebsite/excel`, `laravel/telescope` (dev-only)
- **Quality & Testing**: Pest (with Laravel and Arch plugins), Larastan (level 6), Laravel Pint, GitHub Actions CI

## Makefile Commands

| Command | Description |
| --- | --- |
| `make up` | Start Docker dev stack (`php-fpm`, `nginx`, `mysql`, `mailpit`, `node`) |
| `make down` | Stop Docker dev containers |
| `make test` | Run Pest test suite (`composer test`) |
| `make lint` | Run Laravel Pint check and Larastan level 6 analysis |
| `make fresh` | Run `migrate:fresh --seed` inside `php-fpm` |

## Modules

Enabled modules in load order ([config/modules.php](config/modules.php)):
`Core`, `Catalog`, `Parties`, `Warehouse`, `Purchasing`, `Receiving`, `Empties`, `Sales`, `Van`, `Credit`, `Finance`, `Hr`, `Fleet`, `Reporting`, `Documents`, `Migration`.

Scaffold a new module with:

```bash
php artisan make:module ModuleName
```

## Documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — Modular monolith layout, contracts, domain events, offline sync design, and invariants.
- [docs/DECISIONS.md](docs/DECISIONS.md) — Architectural decisions (`D1`–`D19`), assumptions (`A1`–`A12`), and per-task decision log.

## Module 00 — Project Foundation Progress

- [x] **Task 1**: Application setup (Laravel app, packages, MySQL 8 `utf8mb4`, `Africa/Addis_Ababa`, `en`, database queue/cache, scheduler, `/up` health endpoint, Docker dev stack, Makefile, Pest, Pint, Larastan)
- [x] **Task 2**: Module skeleton (`app/Modules/*` for all 16 modules, `config/modules.php`, `App\Providers\ModuleServiceProvider`, `make:module` Artisan command, and Pest architecture boundary tests)
- [x] **Task 3**: Shared kernel (`app/Support` — `Rounding`, `Money` (ETB), `Qty`, `DomainEvent` (`ShouldDispatchAfterCommit`), `Contracts\Printable`, `BaseDocument`, and `Concerns\{BelongsToBranch, Auditable, PostableDocument}`)
- [x] **Task 4**: Back-office shell (Filament v3 `admin` panel at `/admin`, 12 navigation groups, branded theme, global search disabled, top-bar branch switcher slot)
- [x] **Task 5**: Field PWA shell (`resources/field` Vue 3 + Pinia + vue-router + Dexie + `vite-plugin-pwa` at `/field`, `OfflineQueue` with exponential backoff, `POST /api/field/v1/sync`, `idempotency_keys` table + `IdempotencyService` + `idempotent` middleware, Sanctum token login, and `CameraCapture` with client-side compression)
- [x] **Task 6**: Quality tooling (Pint, Larastan level 6, Pest with transactional `RefreshDatabase` and MySQL 8 CI, GitHub Actions CI workflow, structured JSON logging with `X-Request-Id`, and clean `/api/*` JSON exception handling)
- [x] **Task 7**: Documentation (`README.md` with 5-command setup, `docs/ARCHITECTURE.md`, and `docs/DECISIONS.md` seeded with `D1`–`D19` and `A1`–`A12`)
- [x] **Task 8**: Tests, acceptance, and wrap-up (`make:module` auto-registration in `config/modules.php`, full acceptance test suite, and module inventory below)

## Module 00 Foundation Inventory

- **Tables**: Laravel core (`users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`), Sanctum (`personal_access_tokens`), Spatie Permission (`permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`), Telescope dev (`telescope_entries`, `telescope_entries_tags`, `telescope_monitoring`), and Field PWA (`idempotency_keys`). Business tables arrive in Module 01+.
- **Services & Shared Kernel**: `App\Providers\ModuleServiceProvider`, `App\Providers\Filament\AdminPanelProvider`, `App\Support\Rounding`, `App\Support\Money`, `App\Support\Qty`, `App\Support\DomainEvent`, `App\Support\Contracts\Printable`, `App\Support\BaseDocument`, `App\Support\Concerns\{BelongsToBranch, Auditable, PostableDocument}`, `App\Field\Services\IdempotencyService`, `App\Field\Services\FieldCommandRegistry`, `App\Field\Http\Middleware\EnsureIdempotentRequest`, `App\Http\Middleware\AssignRequestId`.
- **Events**: `App\Support\DomainEvent` base class (`ShouldDispatchAfterCommit`). Domain events arrive in Module 01+.
- **Permissions**: Spatie Permission tables and config installed; roles and granular permissions arrive in Module 01 (`Core`).
- **Settings Keys**: None yet (effective-dated settings store arrives in Module 01 `Core`).
