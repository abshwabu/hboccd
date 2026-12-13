# Van Module

## Responsibility

Owns the Van domain within Haji Buno OCCD ERP.

## Structure

- `VanServiceProvider.php` — Module bindings and event listeners.
- `routes.php` — Module HTTP routes (loaded by `App\Providers\ModuleServiceProvider`).
- `Database/Migrations/` — Module database migrations.
- `Database/Seeders/` — Module database seeders.
- `Tests/` — Module Pest tests.

## Cross-Module Communication

Other modules may interact with `Van` only through classes under `Contracts/`, `DTOs/`, and `Events/`.
