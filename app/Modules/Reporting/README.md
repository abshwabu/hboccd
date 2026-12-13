# Reporting Module

## Responsibility

Owns the Reporting domain within Haji Buno OCCD ERP.

## Structure

- `ReportingServiceProvider.php` — Module bindings and event listeners.
- `routes.php` — Module HTTP routes (loaded by `App\Providers\ModuleServiceProvider`).
- `Database/Migrations/` — Module database migrations.
- `Database/Seeders/` — Module database seeders.
- `Tests/` — Module Pest tests.

## Cross-Module Communication

Other modules may interact with `Reporting` only through classes under `Contracts/`, `DTOs/`, and `Events/`.
