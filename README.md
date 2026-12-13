# Haji Buno OCCD ERP

Multi-branch ERP for an Official Coca-Cola Distributor in Ethiopia (branches: Shashemene and Kofele; currency: ETB; locale: `en`; timezone: `Africa/Addis_Ababa`).

## Stack

- **Runtime**: PHP 8.3+ (`php:8.3-fpm` in Docker), Laravel 13, MySQL 8 (`utf8mb4`)
- **Back Office**: Filament v3 (planned at `/admin`)
- **Field PWA**: Vue 3 + Pinia + Dexie (planned at `/field`, API `/api/field/v1` via Sanctum)
- **Packages**: `filament/filament` (v3), `spatie/laravel-permission`, `laravel/sanctum`, `brick/math`, `brick/money`, `barryvdh/laravel-dompdf`, `maatwebsite/excel`, `laravel/telescope` (dev-only)
- **Quality & Testing**: Pest (with Laravel and Arch plugins), Larastan (level 6), Laravel Pint

## Development Setup

```bash
cp .env.example .env
make up
```

Services started by `docker-compose.yml`:
- `php-fpm` — PHP 8.3 FPM with required extensions (`pdo_mysql`, `bcmath`, `intl`, `zip`, `gd`, `exif`, `pcntl`, `opcache`)
- `nginx` — HTTP server on `http://localhost:8000` (health check at `/up`)
- `mysql` — MySQL 8.0 (`utf8mb4`, `+03:00`)
- `mailpit` — SMTP (`1025`) and web UI (`http://localhost:8025`)
- `node` — Node 22 for Vite asset builds

## Makefile Commands

| Command | Description |
| --- | --- |
| `make up` | Start Docker dev containers (builds images if needed) |
| `make down` | Stop Docker dev containers |
| `make test` | Run Pest test suite (`composer test`) |
| `make lint` | Run Laravel Pint check and Larastan static analysis |
| `make fresh` | Run `migrate:fresh --seed` inside `php-fpm` |

## Module 00 — Project Foundation Progress

- [x] **Task 1**: Application setup (Laravel app, packages, MySQL 8 `utf8mb4`, `Africa/Addis_Ababa`, `en`, database queue/cache, scheduler, `/up` health endpoint, Docker dev stack, Makefile, Pest, Pint, Larastan)
- [x] **Task 2**: Module skeleton (`app/Modules/*` for all 16 modules, `config/modules.php`, `App\Providers\ModuleServiceProvider`, `make:module` Artisan command, and Pest architecture boundary tests)
- [x] **Task 3**: Shared kernel (`app/Support` — `Rounding`, `Money` (ETB), `Qty`, `DomainEvent` (`ShouldDispatchAfterCommit`), `Contracts\Printable`, and `Concerns\{BelongsToBranch, Auditable, PostableDocument}`)
- [x] **Task 4**: Back-office shell (Filament v3 `admin` panel at `/admin`, 12 navigation groups, branded theme, global search disabled, top-bar branch switcher slot)
- [x] **Task 5**: Field PWA shell (`resources/field` Vue 3 + Pinia + vue-router + Dexie + `vite-plugin-pwa` at `/field`, `OfflineQueue` with exponential backoff, `POST /api/field/v1/sync`, `idempotency_keys` table + `IdempotencyService` + `idempotent` middleware, Sanctum token login, and `CameraCapture` with client-side compression)
- [x] **Task 6**: Quality tooling (Pint, Larastan level 6, Pest with transactional `RefreshDatabase` and MySQL 8 CI, GitHub Actions CI workflow, structured JSON logging with `X-Request-Id`, and clean `/api/*` JSON exception handling)

## Modules

Enabled modules (in load order via `config/modules.php`): `Core`, `Catalog`, `Parties`, `Warehouse`, `Purchasing`, `Receiving`, `Empties`, `Sales`, `Van`, `Credit`, `Finance`, `Hr`, `Fleet`, `Reporting`, `Documents`, `Migration`.

Scaffold a new module with:

```bash
php artisan make:module ModuleName
```

See [docs/DECISIONS.md](docs/DECISIONS.md) for architectural decisions and assumptions.
