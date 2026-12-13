# Catalog Module

## Responsibility

Owns the Catalog domain within Haji Buno OCCD ERP.

## Structure

- `CatalogServiceProvider.php` — Module bindings and event listeners.
- `routes.php` — Module HTTP routes (loaded by `App\Providers\ModuleServiceProvider`).
- `Database/Migrations/` — Module database migrations.
- `Database/Seeders/` — Module database seeders.
- `Tests/` — Module Pest tests.

## Cross-Module Communication

Other modules may interact with `Catalog` only through classes under `Contracts/`, `DTOs/`, and `Events/`.
