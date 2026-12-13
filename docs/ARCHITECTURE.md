# Architecture — Haji Buno OCCD ERP

## 1. System Overview

Haji Buno OCCD ERP is a multi-branch **modular monolith** built on **PHP 8.3+**, **Laravel**, and **MySQL 8 (`utf8mb4`)** for an Official Coca-Cola Distributor operating in Ethiopia (**Shashemene** and **Kofele** branches).

- **Currency**: Ethiopian Birr (`ETB`), stored as `DECIMAL(18,2)` for money and `DECIMAL(18,4)` for bottler unit prices. Floats are never used for financial or stock calculations.
- **Locale & Timezone**: English (`en`), `Africa/Addis_Ababa` (`+03:00`).
- **Back Office**: Filament v3 panel at `/admin` with 12 ordered navigation groups (`Operations`, `Purchasing`, `Warehouse`, `Empties`, `Sales`, `Van`, `Credit`, `Finance`, `HR`, `Fleet`, `Reports`, `Administration`) and a top-bar branch switcher slot (`PanelsRenderHook::USER_MENU_BEFORE`).
- **Field Operations**: Offline-first Vue 3 + Pinia + `vue-router` + Dexie + `vite-plugin-pwa` application at `/field`, communicating with `/api/field/v1/*` via Sanctum bearer tokens.

## 2. Modular Monolith Structure

All domain code lives under `app/Modules/<Module>/`. Enabled modules are listed in deterministic boot order in `config/modules.php`:

| # | Module | Domain Responsibility |
| --- | --- | --- |
| 1 | `Core` | Branches, users, roles/permissions, branch scoping, document numbers, SoD service, audit ledger, effective-dated settings |
| 2 | `Catalog` | Products, SKUs, pack sizes (units per case), returnable packaging, price lists, tax/excise/service-charge categories |
| 3 | `Parties` | Customers (walk-in, cash, credit), suppliers/bottler, vans/salesmen, routes |
| 4 | `Warehouse` | Warehouses, batches/expiry dates, FEFO allocation, append-only stock ledger, stock transfers & counts |
| 5 | `Purchasing` | Purchase orders to bottler, bottler invoice pricing/tax calculation (`A`–`H` formula), payables |
| 6 | `Receiving` | Goods receipt notes (GRN), batch/expiry capture, variance handling, putaway |
| 7 | `Empties` | Returnable bottle/crate deposit rules, append-only empties ledger, customer & bottler empties reconciliation |
| 8 | `Sales` | Counter/depot sales orders & invoices (full goods + deposit - empties credit), release gating, reversals |
| 9 | `Van` | Van loads, top-ups, breakage, physical return counts, derived-quantity van settlement |
| 10 | `Credit` | Credit limits, overdue-invoice blocking, credit approvals, collections & aging |
| 11 | `Finance` | Chart of accounts, append-only double-entry journal ledger, cash/bank/cheque/prepaid receipts, bank confirmation |
| 12 | `Hr` | Employees, branch assignments, payroll inputs, salesman commissions/shortage deductions |
| 13 | `Fleet` | Vehicles, fuel logs, maintenance, trip/route assignments |
| 14 | `Reporting` | Operational, stock, empties, van settlement, AR/AP aging, and branch/consolidated financial reports |
| 15 | `Documents` | PDF/Excel printing and export pipelines built on `App\Support\Contracts\Printable` |
| 16 | `Migration` | Opening balances and legacy data import/validation tooling |

### Module Bootstrapping

`App\Providers\ModuleServiceProvider` (registered in `bootstrap/providers.php`) loops through `config('modules.enabled')` in order and:

1. Registers `App\Modules\<Module>\<Module>ServiceProvider`.
2. Loads `Database/Migrations`, `routes.php`, and `Resources/views` (namespaced as lowercase module name).
3. Hooks `Filament\Panel::configureUsing()` to auto-discover Filament Resources, Pages, and Widgets under `app/Modules/<Module>/Filament`.

New modules can be scaffolded with `php artisan make:module <Name>`.

## 3. Contracts, DTOs, and Domain Events

Modules are strictly isolated and **must never import another module's `Models` or `Services` namespaces**.

- **Contracts (`App\Modules\<Provider>\Contracts\*`)**: PHP interfaces owned by the provider module and bound in its `<Module>ServiceProvider`. Consumer modules depend only on the interface.
- **DTOs (`App\Modules\<Provider>\DTOs\*`)**: Immutable `readonly` value objects exchanged across module boundaries.
- **Domain Events (`App\Modules\<Provider>\Events\*`)**: Subclasses of `App\Support\DomainEvent` implementing `Illuminate\Contracts\Events\ShouldDispatchAfterCommit`. Events carry `id` (UUID), `occurred_at` (`Africa/Addis_Ababa`), `branch_id`, `user_id`, `source_type`, and `source_id`, and are only delivered after the enclosing database transaction commits.

These boundaries are enforced automatically on every test run by Pest architecture tests in `tests/Arch/ModuleBoundariesTest.php`.

## 4. Shared Kernel (`app/Support`)

- `App\Support\Rounding`: half-up rounding via `brick/math` (`RoundingMode::HalfUp`) — `Rounding::money()` (scale 2) and `Rounding::unitPrice()` (scale 4). Rejects floats.
- `App\Support\Money`: `brick/money` helper locked to `ETB` with float-free formatting (`Money::format()`).
- `App\Support\Qty`: immutable integer base-unit quantity value object converting between cases + loose units and base units.
- `App\Support\DomainEvent`: post-commit domain event base class.
- `App\Support\Contracts\Printable`: `toPrintData(): array` and `printTemplate(): string` for Module 15 (`Documents`).
- `App\Support\BaseDocument` & `App\Support\Concerns\{BelongsToBranch, Auditable, PostableDocument}`: base model contracts wired to full branch scoping, append-only audit logging, and posting immutability in Module 01 (`Core`).

## 5. Offline Sync Design (Field PWA)

Field staff operate in intermittent connectivity environments via the `/field` PWA:

```text
[Field PWA (Vue 3 + Pinia + Dexie)]
   │
   ├─► OfflineQueue (IndexedDB: hboccd_field.commands)
   │      { uuid, type, payload, createdAt, attempts, status, nextRetryAt, lastError }
   │
   ├─► Background Sync (online event + 15s poll + exponential backoff up to 60s)
   │      POST /api/field/v1/sync  (Bearer Sanctum token)
   │      Body: { commands: [{ uuid, type, payload, created_at }, ...] }
   │
   ▼
[Laravel API: FieldSyncController]
   ├─► FieldCommandRegistry::has($type) ──► unknown? return { uuid, status: 'rejected', reason }
   ├─► IdempotencyService::execute($userId, $uuid, $type, $callback)
   │      └─► DB::transaction + SELECT ... FOR UPDATE on idempotency_keys(key)
   │            • existing key (same user)  ──► { uuid, status: 'duplicate', data: storedResponse }
   │            • existing key (other user) ──► { uuid, status: 'rejected', reason }
   │            • new key                   ──► run FieldCommandHandler, persist response, return { uuid, status: 'applied', data }
   └─► Response: { results: [...] }
          • applied / duplicate ──► remove from IndexedDB queue
          • rejected            ──► move to Rejected list with reason + Retry/Discard UI
          • network/5xx error   ──► increment attempts, schedule nextRetryAt with exponential backoff
```

- Single-endpoint mutating routes can also apply the `idempotent:<command_type>` middleware (`App\Field\Http\Middleware\EnsureIdempotentRequest`) using the `Idempotency-Key` UUID header.
- Photos captured via `CameraCapture.vue` are resized (max 1280px) and JPEG-compressed on-device before upload.

## 6. Cross-Cutting Invariants

1. **Branch Isolation**: Every transactional table carries `branch_id` and applies `BelongsToBranch`.
2. **Immutability & Append-Only Ledgers**: Posted documents cannot be edited; corrections happen via reversals. Stock, empties, journal, and audit ledgers are strictly append-only.
3. **Concurrency**: Stock and monetary mutations execute inside `DB::transaction()` with pessimistic row locks (`lockForUpdate()`).
4. **Separation of Duties (SoD)**: Enforced in code by the SoD service (creator cannot approve/post their own controlled documents).
5. **Observability & Error Handling**: Every HTTP request is tagged with `X-Request-Id` (`AssignRequestId` middleware -> Laravel `Context` -> structured JSON logs via Monolog `JsonFormatter`). All `/api/*` errors return clean `{ message, error, request_id }` JSON envelopes.
