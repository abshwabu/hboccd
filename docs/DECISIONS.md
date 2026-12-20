# Architectural Decisions & Assumptions

## Core Architectural Decisions

- **D1 — Branch Separation**: Shashemene and Kofele operate with fully separate operational, inventory, customer, empties, and financial data. Every transactional table includes `branch_id` and is protected by the `BelongsToBranch` scope. Cross-branch visibility is restricted to authorized head-office roles via explicit branch switching and consolidated reports.
- **D2 — All Modules in Scope**: The ERP is structured as a 16-module modular monolith under `app/Modules/`: `Core`, `Catalog`, `Parties`, `Warehouse`, `Purchasing`, `Receiving`, `Empties`, `Sales`, `Van`, `Credit`, `Finance`, `Hr`, `Fleet`, `Reporting`, `Documents`, and `Migration`. Modules communicate only through provider-owned `Contracts`, `DTOs`, and post-commit `Events`.
- **D4 — Excise and Service Charge Rules**: Bottler invoices follow the exact Ethiopian OCCD tax and charge formula, with each line/component rounded half-up to 2 decimal places (`App\Support\Rounding::money()`):
  - `A = sum(qty × unit_price)`
  - `B = 25% × A` (soft drinks excise)
  - `C = 10% × A` (carbonated mineral water excise)
  - `D = sum(qty × fixed_service_charge_per_case)` (no excise applied to `D`)
  - `E = A + B + C + D`
  - `F = 15% × E` (VAT)
  - `G = E + F`
  - `H = 3% × (A + D)` (withholding tax)
  - `Payable = G - H`
- **D11 — Bank-Only Non-Cash Electronic Payments**: Accepted payment methods are `cash`, `bank` (requiring bank name and transaction reference number), `cheque`, `prepaid`, and `credit`. Mobile money is explicitly out of scope.
- **D13 — Van Quantity Model**: Van salesmen do not record individual customer sales in the system. End-of-day van settlement derives sold quantities strictly from `load + top-ups - breakage - physical return count`, valued against the active van price list.
- **D16 — MySQL 8 and Web-App Van (Field PWA)**: MySQL 8 (`utf8mb4`) is the single transactional database. Field and van workflows run in an installable, offline-first Vue 3 + Pinia + Dexie PWA served at `/field` (syncing via `/api/field/v1/sync`) rather than a native mobile app.
- **D19 — Strict Separation of Duties (SoD)**: Separation of duties is enforced in application code via a dedicated SoD service—not by policy alone. The user who creates a controlled document cannot approve or post it.

## Key Assumptions

- **A1 — Branch Visibility**: Standard branch operators can view and transact only within their assigned branch. Multi-branch/head-office users switch active branch context explicitly in the top bar and view cross-branch totals only in Reporting.
- **A2 — Quantity Tiers**: Customer pricing and volume discounts may vary by quantity tiers and customer segments, configured as effective-dated pricing rules rather than hardcoded logic.
- **A4 — Single Van Price List**: Each branch uses a single active van-sale price list effective on the settlement date rather than separate price lists per van.
- **A5 — Deposit Settings**: Returnable bottle and crate deposit amounts are stored as effective-dated settings so rate changes from the bottler take effect without code deployments or retroactive distortion of posted documents.
- **A7 — 4-Decimal Bottler Unit Prices**: Bottler unit prices are stored at `DECIMAL(18,4)` and rounded half-up via `App\Support\Rounding::unitPrice()`, while invoice subtotals, taxes, and payables are `DECIMAL(18,2)` via `Rounding::money()`. Floats are prohibited.
- **A8 — Stack**: PHP 8.3+, Laravel, MySQL 8 (`utf8mb4`), Filament v3 back office (`/admin`), Vue 3 + Pinia + `vue-router` + Dexie + `vite-plugin-pwa` field app (`/field`), Sanctum, Pest (with Laravel & Arch plugins), Pint, and Larastan (level 6).
- **A12 — Bank Payment Confirmation**: Bank transfers must capture both the bank name and transaction reference number and require confirmation/verification before stock release or customer balance clearance.

---

## Implementation Decision Log

### 2026-12-13 — Module 00, Task 1: Application Setup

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

### 2026-12-13 — Module 00, Task 2: Module Skeleton

1. **Module Loading & Ordering**
   - `config/modules.php` defines the ordered list of all 16 enabled modules (`Core`, `Catalog`, `Parties`, `Warehouse`, `Purchasing`, `Receiving`, `Empties`, `Sales`, `Van`, `Credit`, `Finance`, `Hr`, `Fleet`, `Reporting`, `Documents`, `Migration`) and uses `dirname(__DIR__).'/app/Modules'` for `path` so the config file can also be required directly by Pest architecture tests before the Laravel container boots.
   - `App\Providers\ModuleServiceProvider` registers each module's `<Module>ServiceProvider`, loads `Database/Migrations`, `routes.php`, and `Resources/views` (namespaced as lowercase module name), and hooks into `Filament\Panel::configureUsing()` to automatically discover Filament Resources, Pages, and Widgets under `app/Modules/<Module>/Filament` for any configured panel.

2. **Test Suite Integration**
   - `phpunit.xml` includes `tests/Arch` (`Arch` testsuite) and `app/Modules/*/Tests` (`Modules` testsuite), and `tests/Pest.php` binds `Tests\TestCase` and `RefreshDatabase` to module test directories.
   - `tests/Arch/ModuleBoundariesTest.php` enforces that no module may import another module's `Models` or `Services` namespaces; cross-module interaction is permitted via `Contracts`, `DTOs`, and `Events`.

### 2026-12-13 — Module 00, Task 3: Shared Kernel (`app/Support`)

1. **No-Float Money & Rounding**
   - `App\Support\Rounding` and `App\Support\Money` accept only `BigDecimal|int|string` (no `float`), enforcing `RoundingMode::HalfUp` at scale 2 for ETB money and scale 4 for bottler unit prices.
   - `Money::format()` formats directly from the exact `BigDecimal` string (never via PHP `float` / `number_format`), preserving full `DECIMAL(18,2)` precision.

2. **Qty Value Object**
   - `App\Support\Qty` stores integer base units and an optional pack size (`unitsPerCase`). Because PHP does not allow declaring a static method and an instance method with the same name on one class, `Qty` provides explicit `fromCases()` / `fromUnits()` / `casesCount()` / `totalUnits()` methods alongside typed `__callStatic` / `__call` dispatchers with PHPDoc `@method` annotations so both `Qty::cases(...)` / `Qty::units(...)` and `$qty->cases()` / `$qty->units()` work with full static analysis support.

3. **DomainEvent & BaseModel Traits**
   - `App\Support\DomainEvent` implements `Illuminate\Contracts\Events\ShouldDispatchAfterCommit` and captures `id` (UUID), `occurred_at` (`Africa/Addis_Ababa`), `branch_id`, `user_id`, `source_type`, and `source_id`.
   - `App\Support\Concerns\{BelongsToBranch, Auditable, PostableDocument}` ship with documented, unit-test-ready method signatures and safe defaults, composed into `App\Support\BaseDocument`; global branch scoping, audit ledger recording, and posting immutability guards will be wired in Module 01 (`Core`).

### 2026-12-13 — Module 00, Task 4: Back-Office Shell (Filament)

1. **Admin Panel Configuration**
   - `App\Providers\Filament\AdminPanelProvider` registers the default Filament v3 panel `admin` at `/admin` with brand name `Haji Buno OCCD ERP`, `Color::Red` primary + `Color::Slate` gray palette, collapsible desktop sidebar, and global search disabled (`globalSearch(false)`).
   - The 12 navigation groups (`Operations`, `Purchasing`, `Warehouse`, `Empties`, `Sales`, `Van`, `Credit`, `Finance`, `HR`, `Fleet`, `Reports`, `Administration`) are defined in order as `AdminPanelProvider::NAVIGATION_GROUPS`.
   - `App\Models\User` implements `FilamentUser` returning `true` by default; Module 01 (`Core`) will enforce role/branch access rules.

2. **Top-Bar Branch Switcher Slot**
   - Registered via `PanelsRenderHook::USER_MENU_BEFORE` rendering `resources/views/filament/topbar-branch-switcher-slot.blade.php` (`data-slot="branch-switcher"`), reserving space in the top bar for Module 01's interactive branch switcher.

### 2026-12-13 — Module 00, Task 5: Field PWA Shell

1. **Field PWA Architecture**
   - Mounted at `/field/{any?}` via `resources/views/field.blade.php` and built from `resources/field/` using Vue 3, Pinia, `vue-router` (HTML5 history rooted at `/field`), Dexie (`hboccd_field` IndexedDB), Tailwind CSS v4, and `vite-plugin-pwa`.
   - `OfflineQueue` stores queued commands (`uuid`, `type`, `payload`, `createdAt`, `attempts`, `status`, `nextRetryAt`, `lastError`) in IndexedDB and syncs against `POST /api/field/v1/sync` with exponential backoff (`min(60s, 2s * 2^attempts)`).
   - `CameraCapture.vue` resizes captured photos to max 1280px and compresses them to JPEG (quality `0.72`) on an offscreen `<canvas>` before upload.

2. **Server-Side Idempotency & Sync Pipeline**
   - `idempotency_keys` table (`key`, `user_id`, `command_type`, `response` JSON, `created_at`) backed by `App\Field\Services\IdempotencyService` (using `DB::transaction` + `lockForUpdate()`) and `idempotent` route middleware (`App\Field\Http\Middleware\EnsureIdempotentRequest`).
   - `App\Field\Services\FieldCommandRegistry` allows later modules to register domain command handlers implementing `App\Field\Contracts\FieldCommandHandler`; ships with a built-in `ping` handler (`PingCommandHandler`) for end-to-end sync verification without TODO stubs.
   - `POST /api/field/v1/auth/login`, `GET /api/field/v1/auth/me`, and `POST /api/field/v1/auth/logout` authenticate field devices via Sanctum personal access tokens.

### 2026-12-13 — Module 00, Task 6: Quality Tooling

1. **Structured JSON Logging & Request Correlation**
   - `App\Http\Middleware\AssignRequestId` is prepended globally in `bootstrap/app.php`, reading a validated incoming `X-Request-Id` header or generating a UUID, adding `request_id` (alongside `http_method` and `http_path`) to Laravel `Context`, and echoing `X-Request-Id` on every response.
   - `config/logging.php` defines a `json` channel using `Monolog\Formatter\JsonFormatter` and defaults `LOG_STACK` to `json` (and `stderr` formatter to `JsonFormatter`), so every log line is valid structured JSON containing `extra.request_id`.

2. **Clean API Exception Handling**
   - `bootstrap/app.php` renders consistent JSON envelopes (`{ message, error, request_id }` plus `errors` on 422) for all `/api/*` routes, hiding raw exception messages on 500 responses when `APP_DEBUG=false`.

3. **CI & MySQL Test Execution**
   - `.github/workflows/ci.yml` runs three jobs on PHP 8.3: `lint` (`composer lint`), `analyse` (`composer analyse` at Larastan level 6), and `test` (`composer test` against a `mysql:8.0` service with `utf8mb4` and `Africa/Addis_Ababa`, with `RefreshDatabase` running each test inside a rolled-back transaction).
   - `phpunit.xml` keeps non-forced SQLite `:memory:` defaults so local `composer test` runs fast without a MySQL daemon, while `DB_CONNECTION=mysql` in CI (or locally) switches Pest to MySQL 8 seamlessly.

### 2026-12-13 — Module 00, Task 7: Documentation

1. **Baseline Documentation Structure**
   - `README.md` provides a 5-command Docker setup and module/tooling reference.
   - `docs/ARCHITECTURE.md` documents the 16-module layout, provider-owned Contracts/DTOs/Events boundaries, `app/Support` shared kernel, and the `/field` offline sync pipeline.
   - `docs/DECISIONS.md` consolidates the core project decisions (`D1`, `D2`, `D4`, `D11`, `D13`, `D16`, `D19`) and assumptions (`A1`, `A2`, `A4`, `A5`, `A7`, `A8`, `A12`) alongside the chronological implementation log.

### 2026-12-13 — Module 00, Task 8: Tests, Acceptance & Wrap-Up

1. **Auto-Registration in `make:module`**
   - Updated `App\Console\Commands\MakeModuleCommand` to append newly scaffolded module names to the `enabled` array in `config/modules.php` automatically (respecting `modules.config_path` for isolated testing), satisfying the acceptance criterion that adding a module with `make:module` registers it without manual edits elsewhere.

### 2026-12-13 — Module 01, Task 1: Branches and Users

1. **Branch Context & `BelongsToBranch` Global Scope**
   - `App\Modules\Core\Contracts\BranchContextContract` is bound to `App\Modules\Core\Services\BranchContext` (session keys `core.branch_id` and `core.branch_consolidated`).
   - `App\Support\Concerns\BelongsToBranch` resolves `BranchContextContract` from the container (preserving module boundaries), scopes queries to the active `branch_id`, auto-fills `branch_id` on `creating`, and throws `ConsolidatedModeWriteException` on any `creating`, `updating`, or `deleting` attempt while in Consolidated mode.
   - Only `Owner` and `General Manager` roles (`config/core.php`) may switch branches or enter Consolidated mode via the Filament top-bar switcher (`POST /admin/branch-context`).

2. **Authentication, Lockout, Password Policy, Session Timeout & Optional TOTP**
   - `AuthService` accepts `username`, `phone`, or `email`, enforces 5-attempt / 15-minute lockout, records `last_login_at`, and verifies optional RFC 6238 TOTP codes via pure-PHP `TotpService` (no external 2FA dependency required).
   - `PasswordPolicy` sets Laravel's default password rule to min 10 chars with mixed case, letters, numbers, and symbols.
   - `ApplyBranchAndSessionPolicy` enforces idle session timeout from `config('core.session_timeout_minutes', 30)` (ready to read from effective-dated settings in Task 5).

### 2026-12-13 — Module 01, Task 2: Roles and Permissions

1. **Branch-Scoped Role Assignments (`role_assignments`)**
   - Role and permission definitions live in Spatie's `roles`, `permissions`, and `role_has_permissions` tables, while user-to-role assignments live in `role_assignments(user_id, role_id, branch_id)` where `branch_id = null` grants the role across all branches.
   - `App\Modules\Core\Services\AccessService` (`AccessServiceContract`) resolves `can($user, $permission, $branchId)` against `role_assignments` + the active `BranchContext`, and is wired into Laravel's `Gate::before()` for all dot-separated `module.resource.action` abilities as well as Filament policies (`ModuleResourcePolicy`, `BranchPolicy`, `UserPolicy`).

2. **Extensible Permission Registry & 16 Roles**
   - `PermissionRegistry::register($module, $resources, $actions)` lets every module register its own `module.resource.action` permissions with standard actions (`view`, `create`, `edit`, `approve`, `post`, `reverse`, `export`, `view_cost`).
   - `RolesAndPermissionsSeeder` seeds all 16 official roles (`Owner/General Manager`, `Operations Manager`, `Sales Manager`, `Warehouse Manager/Supervisor`, `Storekeeper`, `Picker/Checker/Loader`, `Cashier`, `Empties Clerk`, `Salesman/Van driver`, `Dispatcher`, `Security Officer`, `Finance/Accountant`, `HR Officer`, `Quality and Safety Officer`, `Order Desk`, `System Administrator`) and initial module permissions, editable via `/admin/role-permission-matrix`.

### 2026-12-13 — Module 01, Task 3: Settings Engine

1. **Effective-Dated Settings Architecture**
   - `setting_definitions` defines metadata, defaults, validation rules, and whether a setting is branch-scoped (`is_branch_scoped`). `settings` stores effective-dated value rows (`effective_from`, `effective_to`, `changed_by`); writing a new effective-dated value closes the prior overlapping row (`effective_to = effective_from - 1 day`) in a transaction so full history is preserved.
   - `Settings::get($key, $branchId, $date)` resolves branch override first (for branch-scoped keys), then global (`branch_id IS NULL`), then `setting_definitions.default`.
   - `SettingsSeeder` seeds all 24 baseline keys (tax rates `15`/`3`/`25`/`10`, warehouse targets/windows, `session_timeout_minutes = 120`, `interbranch_transfers_enabled = false`, `damaged_empties_credit_mode = 'none'`, and nullable limits/tolerances that must be configured before go-live).
   - `ApplyBranchAndSessionPolicy` reads `session_timeout_minutes` from `SettingsContract` with fallback to `config('core.session_timeout_minutes', 120)` when settings are not yet seeded.

### 2026-12-13 — Module 01, Task 4: Document Numbering

1. **Row-Locked Sequence Generation & Gap Detection**
   - `DocumentNumber::next($type, $branchId)` (`DocumentNumberService`, bound to `DocumentNumberContract`) runs inside `DB::transaction()` with `lockForUpdate()` on `document_sequences(branch_id, type)`, formats `{BRANCH_CODE}-{PREFIX}-{PADDED_SEQ}` (e.g. `SHA-PO-000123`), increments `next_number`, and records the issued number in `document_numbers`.
   - `DocumentGapDetector` checks registered transactional module tables (`registerSource($type, $table, $numberColumn)`) or falls back to `document_numbers` to detect any missing sequence integers in `1..(next_number - 1)`. Exposed via both `php artisan core:document-gaps` and the Filament `DocumentGapReport` page (`/admin/document-gap-report`).

### 2026-12-13 — Module 01, Task 5: Immutable Documents

1. **`PostableDocument` Lifecycle & Immutability Guard**
   - `App\Support\Concerns\PostableDocument` enforces `draft -> posted -> reversed` transitions, throwing `App\Support\Exceptions\ImmutableDocumentException` on any direct `update()` or `delete()` once a document is posted or reversed.
   - `post(?User $user)` transitions inside `DB::transaction()` and dispatches `App\Modules\Core\Events\DocumentPosted` (`ShouldDispatchAfterCommit`).
   - `reverse(string $reason, User $user, ?User $approver = null, ?Model $reversalDocument = null)` enforces the document's `.reverse` permission via `AccessServiceContract`, validates supervisor approval (and separation of duties) via `ReversalApprovalCheckerContract` when enabled (`reversal_requires_supervisor_approval` setting or model override), creates an append-only `DocumentReversal` record, marks the document `reversed`, and dispatches `DocumentReversed` after commit.

### 2026-12-13 — Module 01, Task 6: Approval Engine

1. **Multi-Step Approval Workflow & Posting Gate**
   - `approval_rules` matches by `document_type`, `branch_id` (branch rule overriding global `null`), and exact `DECIMAL(18,2)` `min_value` / `max_value` using `BigDecimal` (no floats).
   - `Approvals::request($document, $value)` creates an `ApprovalRequest` and ordered `ApprovalStep` rows and notifies active users holding step 1's role on that branch (excluding the requester). `Approvals::approve($step, $user, $comment)` enforces sequence order, branch role membership, and SoD (requester cannot self-approve), notifies the next step's role, and marks the request `approved` when all steps complete.
   - `PostableDocument::post()` automatically calls `ApprovalServiceContract::assertApprovedForPosting($this)`, throwing `ApprovalRequiredException` if a document has a pending or rejected approval request.
   - `ApprovalRuleResource` (`/admin/approval-rules`) provides the back-office UI under `Administration`, gated by `ApprovalRulePolicy` (`core.approval_rules.*`).

### 2026-12-13 — Module 01, Task 7: Separation-of-Duties Engine

1. **Strict 10-Rule SoD Engine (`config/sod.php`)**
   - `document_actions` is an append-only ledger linking related documents (e.g., PO -> GRN -> Supplier Invoice -> Payment) via `chain_key`.
   - `App\Modules\Core\Contracts\SodActions` exposes all canonical action key constants under `Contracts/` so every module can call `SeparationOfDuties::assert()` / `assertAndRecord()` without violating module boundaries.
   - All 10 SoD rules are enforced in code (`SeparationOfDutiesService`) with **no manager override** (even `Owner/General Manager` receives `SodViolation`), including Rule 2's narrow GM-approved unordered-receipt exception, Rule 3's Finance role block on GRN/stock posting, and Rule 5's picker-never-sole-counter check.

### 2026-12-13 — Module 01, Task 8: Audit, Deviations, Attachments & Notifications

1. **Append-Only Audit Trail**
   - `audit_logs` is protected by both Eloquent guards (`ImmutableDocumentException`) and database `BEFORE UPDATE` / `BEFORE DELETE` triggers (created for MySQL/MariaDB and SQLite so both local tests and production enforce append-only integrity at the DB engine level).
   - `Auditable` records `created` and `updated` diffs automatically; `PostableDocument` records `posted` and `reversed` events; `AuditLogResource` provides a read-only Filament viewer with filters and CSV export.

2. **Deviations, Attachments, Notifications, Retention & Downtime**
   - `Deviations::require($process, $document)` blocks workflow progression with `DeviationRequiredException` until an approved `DeviationLog` exists (enforcing SoD on approval).
   - `AttachmentService` stores files on the private `local` disk with MIME/10MB validation and generates 320px JPEG thumbnails via GD; exposed via reusable `AttachmentUpload` in Filament and `POST /api/field/v1/attachments` for Field PWA camera uploads.
   - `NotificationService` sends `database` + `mail` notifications (Filament bell enabled via `databaseNotifications()`, Field PWA feed at `/api/field/v1/notifications`); `SmsChannelContract` ships with a documented `LogSmsChannel` default.
   - `Archivable` prohibits hard deletes on business tables in favor of `archive()`; `SupportsDowntimeEntry` enables permission-gated (`core.downtime.backdate`) backdating with `late_entry_reason` and `manual_document_no`, surfaced in `DowntimeAuditReport`.

### 2026-12-13 — Module 01, Task 9: Tests, Acceptance & Wrap-Up

1. **Full Control-Plane Auditing & Concurrency Hardening**
   - Enabled `Auditable` on `User` (excluding `password`, `remember_token`, `two_factor_secret`, `updated_at`), `Branch`, `RoleAssignment`, `Setting`, and `ApprovalRule`, and added per-branch `roleAssignments` management to `UserResource`.
   - `AuditLog` applies a read-only global branch scope so system audit entries remain writable even when an Owner/GM operates in Consolidated mode.
   - `DocumentNumberService::next()` runs with `DB::transaction(..., 5)` retry attempts and is verified across 20 concurrent PHP child processes with zero duplicates.

### 2026-12-13 — Module 02, Task 1: Catalog Tables

1. **Precision & Non-Returnable Invariant**
   - `price_components.bottler_unit_price` and `price_list_items.price_pre_vat` use `DECIMAL(18,4)` cast as `string`; `service_charge_per_case` and `returnable_deposits.deposit_amount` use `DECIMAL(18,2)` cast as `string`.
   - `ReturnableLink::saving()` enforces that non-returnable products (e.g. PET with `is_returnable = false`) cannot have returnable links.
   - `ExciseClassSeeder` idempotently seeds `SOFT_DRINK` (`25%`), `CARBONATED_WATER` (`10%`), and `NONE` (`0%`) effective `2020-01-01`.
   - `ProductBranchLevel` uses `BelongsToBranch` and references `branches(id)` via FK without importing `Core\Models\Branch`, preserving strict modular monolith boundaries.

### 2026-12-13 — Module 02, Task 2: Calculation Services & Contracts

1. **Exact Half-Up Arithmetic (`brick/math`, Zero Floats)**
   - `LandedCostCalculator`, `SupplierInvoiceCalculator`, `PriceResolver`, and `DepositResolver` use `Brick\Math\BigDecimal` and `App\Support\Rounding` exclusively (no PHP floats).
   - `SupplierInvoiceCalculator` computes `A` from line totals (honouring supplied `bottlerLineTotal` and recording line variance), groups `A` by excise class (`SOFT_DRINK` 25% -> `B`, `CARBONATED_WATER` 10% -> `C`), sums fixed per-case service charges (`D`, no excise), sums rounded parts into `E`, computes `F = 15% * E` from rounded `E`, `G = E + F`, `H = 3% * (A + D)`, and `payable = G - H`.
   - `PriceResolver` enforces channel & tier precedence (`van` channel -> van list; standard channel -> customer fixed tier > quantity tier > standard base), delegates promotional discounts to `PromotionApplier` (`NoOpPromotionApplier` default), prevents negative prices, and flags below-cost prices.

### 2026-12-13 — Module 02, Task 3: Admin UI, Price Approvals & Demo Seeder

1. **Approved-Only Effective Pricing & SoD Rule 10**
   - `LandedCostCalculator`, `SupplierInvoiceCalculator`, and `PriceResolver` filter `PriceComponent` and `PriceListItem` by `whereNotNull('approved_by')` so unapproved draft proposals never affect live pricing.
   - `PriceApprovalService` enforces `catalog.price_lists.approve` permission and SoD Rule 10 (proposer cannot approve), automatically closing prior overlapping approved periods (`effective_to = effective_from - 1 day`).
   - `CatalogDemoSeeder` seeds Coke 300ml (`434.4348`, `70.00`, `SOFT_DRINK` -> `613.04` ex-VAT / `705.00` incl. VAT), Fanta 300ml, Coke Zero 300ml, Ambo 330ml (`CARBONATED_WATER`), Coke 500ml PET (`is_returnable = false`), empty case, and bottle/crate/pallet deposits, computing all selling prices from components per Decision D6.

### 2026-12-13 — Module 02, Task 4: Tests, Acceptance & Wrap-Up

1. **Acceptance Verification (`CatalogAcceptanceTest`)**
   - Verified exact Ethiopian OCCD arithmetic against real-world bottler figures: Coke 300ml shelf price (`434.4348 -> 613.04 ex VAT -> 705.00 incl VAT`), 1,650 Coke + 450 Fanta bottler invoice (`A 912,313.11`, `B 228,078.28`, `C 0.00`, `D 147,000.00`, `E 1,287,391.39`, `F 193,108.71`, `G 1,480,500.10`, `H 31,779.39`, `payable 1,448,720.71`, with `0.03` reported 4-decimal recomputation difference), mixed 25%/10% excise classes, tier resolution (`1–9` standard, `10+` qty tier, fixed customer tier override, van channel ignoring tiers), future effective-dating, unapproved-row exclusion + SoD Rule 10 enforcement, 24RB returnables (`24 bottles + 1 crate`) vs PET (`0.00`), and the full manager SKU/pricing/publishing workflow.

### 2026-12-13 — Module 03, Task 1: Customers

1. **Walk-In Isolation (CUS-09), Effective-Dated Terms & PII Gating**
   - `Customer` restricts `type` to `account` or `other_party` (rejecting any attempt to store walk-ins); counter walk-in sales use `App\Modules\Parties\DTOs\WalkInParty` (`id_number` required, `name` optional, `hasCredit() === false`, `hasBalance() === false`).
   - Account opening defaults `status = pending`, `credit_limit = 0.00`, `terms_days = 0`, `price_tier_id = null` until a manager with `parties.customers.approve` activates it via `CustomerAccountService::activateAccount()`.
   - Subsequent credit limit, payment terms, and price tier changes are recorded in `customer_term_changes` with `effective_from` / `effective_to`, audited via `Auditable`, and governed by SoD Rule 10 (`SodActions::CREDIT_LIMIT_PROPOSE/APPROVE` and `SodActions::PRICE_CHANGE_PROPOSE/APPROVE`).
   - Added `parties.customers.view_pii` permission so customer/collector `phone` and `id_number` are visible in Filament only to authorised roles (`Owner/General Manager`, `Sales Manager`, `Finance/Accountant`, `Order Desk`, `Cashier`).
   - Exposed `Core\Contracts\AttachmentServiceContract` so `Parties` and future modules can store private-disk polymorphic attachments without importing `Core\Services\AttachmentService`.

### 2026-12-13 — Module 03, Task 2: Suppliers, Banks, Routes & Reason Codes

1. **Reference Masters & Branch Isolation**
   - `suppliers`, `supplier_plants`, `banks`, and `reason_codes` are global company masters, while `bank_accounts`, `routes`, and `outlets` are branch-scoped via `BelongsToBranch`.
   - `PartiesReferenceSeeder` idempotently seeds `East Africa Bottling S.C.` (`bottler`) with 4 bottling plants, `Commercial Bank of Oromia` and `Awash Bank` (per Decision D11), and all required `stock_count` (`A`–`G`), `short_pick` (`S`, `D`, `L`, `O`), `adjustment`, and `loss` reason codes.
   - Added granular `parties.banks.*`, `parties.routes.*`, and `parties.reason_codes.*` permissions in `RolesAndPermissionsSeeder` and dedicated Filament maintenance screens (`SupplierResource`, `BankResource`, `RouteResource`, `ReasonCodeResource`).

### 2026-12-13 — Module 03, Task 3: Import Framework

1. **Reusable Cross-Module Import Engine (`app/Modules/Migration`)**
   - `Migration` owns `import_runs`, `import_errors`, `ImportDefinition`, `ImportRegistryContract`, `ImportRunnerContract`, `SpreadsheetReader` (via PhpSpreadsheet for `.xlsx` and `.csv`), `ProcessImportChunkJob`, and the Filament `ImportsPage` (`/admin/imports`).
   - Domain modules (`Catalog`, `Parties`, and later `Warehouse`, `Empties`, `Finance`, `Hr`) register their own `ImportDefinition` implementations via `ImportRegistryContract` during `boot()`, preserving strict modular monolith boundaries.
   - `dryRun()` validates every row and executes `dataQualityChecks()` without modifying any business table; `commit()` runs chunked transactional jobs (`ProcessImportChunkJob`) so a failed chunk rolls back cleanly and is logged while valid chunks commit, and every `rowToModel()` performs an idempotent natural-key upsert so re-running a file is safe.
   - `ProductsImportDefinition` implements source-data quality checks for blank `status`/`weight_kg`, master-vs-computed landed/shelf price mismatches beyond `price_difference_tolerance` (reporting both values, e.g. Coke Zero 300ml `682.04` vs `613.04`), and missing referenced `empty_case_code` SKUs.

### 2026-12-13 — Module 03, Task 4: Tests, Acceptance & Wrap-Up

1. **Customer Activation SoD & Sales Eligibility Contract**
   - Added `customers.created_by` (auto-populated from `auth()->id()` on create) so `CustomerAccountService::activateAccount()` enforces that the activating manager differs from the user who opened/proposed the account.
   - Exposed `canBeInvoiced(Customer)`, `assertCanBeInvoiced(Customer)`, and `activeCollectors(Customer)` on `CustomerAccountServiceContract` for Module 09 (`Sales`) and warehouse collection verification.
   - Verified end-to-end Excel (`.xlsx`) 100-row dry-run/commit/idempotent re-import, `682.04` vs `613.04` price-mismatch & blank-status detection, branch isolation for customers & bank accounts, active-only collectors, and runtime registration of third-party module importers in `PartiesAcceptanceTest`.

### 2026-12-14 — Module 04, Task 1: Warehouse Structure

1. **Zones, Locations & Batches Schema**
   - `zones` and `locations` carry `branch_id` and apply `BelongsToBranch`, `Auditable`, and `Archivable`; `locations.capacity_units` stores integer base units and `shareable_rule` JSON governs mixed-SKU and mixed-batch rules.
   - `batches` enforces `unique(product_id, batch_code)` and provides `isBlocked()`, `isExpired()`, `remainingShelfLifeDays()`, `block()`, and `unblock()`.
   - `WarehouseLayoutSeeder` seeds all 8 zone types (`main`, `sub_main`, `receiving`, `loading_bay`, `quarantine`, `empties`, `expired_hold`, `returns`) and 13 locations per branch; `LocationsImportDefinition` (`warehouse.locations`) registers with `ImportRegistryContract` during `WarehouseServiceProvider::boot()`.

### 2026-12-14 — Module 04, Task 2: Stock Tables & Ledger Verification

1. **Append-Only `stock_ledger` & Verifiable `stock_balances`**
   - `stock_balances` enforces `unique(branch_id, product_id, batch_id, location_id, status)` across the 5 canonical statuses (`available`, `reserved`, `in_transit`, `quarantine`, `written_off` in `Warehouse\DTOs\StockStatus`) with integer base units.
   - `stock_ledger` is append-only at both Eloquent (`ImmutableDocumentException`) and database trigger levels (`BEFORE UPDATE` and `BEFORE DELETE` triggers for MySQL/MariaDB and SQLite).
   - `StockLedgerVerifier` and `php artisan ledger:verify {--branch=}` recompute expected balances from `stock_ledger` and fail with exit code `1` if any mismatch exists against `stock_balances`.

### 2026-12-14 — Module 04, Task 3: StockService (Single Entry Point)

1. **Row-Locked Transactional Stock Engine (`StockServiceContract`)**
   - All stock mutations (`receive`, `issue`, `reserve`, `release`, `changeStatus`, `transfer`, `reverse`) run inside `DB::transaction()` with `lockForUpdate()` on `stock_balances`, write matching `stock_ledger` rows atomically, refuse any negative resulting balance, and dispatch `Warehouse\Events\StockMoved` (`ShouldDispatchAfterCommit`).
   - `reserve()` enforces strict FEFO (`expiry_date ASC`, `pick_priority ASC`), excluding expired batches (`expiry_date <= asOf`), blocked batches (`blocked_at IS NOT NULL`), inactive/blocked locations, and non-sellable zones (`quarantine`, `expired_hold`, `returns`, `empties`). `issue()` also refuses expired or blocked batches.

### 2026-12-14 — Module 04, Task 4: FEFO Allocator & Guard

1. **Deterministic FEFO Tie-Breaking & Audited Overrides**
   - `FefoAllocator::allocate()` orders sellable `available` balances by `batches.expiry_date ASC`, then oldest positive receipt timestamp (`MIN(stock_ledger.posted_at)`), then `locations.pick_priority ASC`; `StockService::reserve()` delegates directly to `FefoAllocator` with `lock => true`.
   - `FefoGuard::assertRelease()` blocks releasing a newer batch while any older non-expired, non-blocked available batch of the same SKU exists in the branch, unless a supervisor holding `warehouse.stock.approve` supplies an override reason (recorded in `fefo_overrides`, audited via `Auditable`, and tracked by `complianceSummary()`). Expired batches are always refused even with an override.

### 2026-12-14 — Module 04, Task 5: Stock Transfers

1. **In-Transit Accounting & Inter-Branch Controls**
   - `StockTransferService` numbers transfers via `DocumentNumber::next('TRF', $fromBranchId)` and moves stock to `in_transit` on `dispatch()`, clearing `in_transit` to `available` at the destination on `receive()` (or reversing dispatch ledger entries on `cancel()`).
   - Inter-branch transfers (`type = branch` or differing source/destination branches) are gated by the effective-dated `interbranch_transfers_enabled` setting (default `false`) and require a distinct user with `warehouse.transfers.post` on the receiving branch to confirm receipt.
   - Added `StockServiceContract::completeInterbranchTransit()` so `StockService` remains the single transactional entry point for all stock ledger and balance mutations.

### 2026-12-14 — Module 04, Task 6: Live Stock Views, Alert Queries & OpeningStock Importer

1. **Alert Queries & `Qty` Display**
   - `StockQueryServiceContract` exposes `bySku()`, `byBatch()`, `byLocation()`, `byStatus()`, `minMaxStatus()`, `stockNearExpiry($days)`, `belowMin()`, and `aboveMax()` using `product_branch_levels` from Module 02 and `App\Support\Qty` (`cases + loose`) formatting on every screen.
   - `OpeningStockImportDefinition` (`warehouse.opening_stock`) is registered in `ImportRegistryContract` for Module 18 cutover and writes exclusively through `StockServiceContract::receive()` with deterministic `OPN-...` document numbers for idempotent re-runs.

### 2026-12-14 — Module 04, Task 7: Tests, Acceptance & Wrap-Up

1. **Concurrency Resilience & Full Module 04 Acceptance Verification**
   - Configured `StockService` write transactions (`receive`, `issue`, `reserve`) with 5 retry attempts (`DB::transaction(..., 5)`) alongside `SELECT ... FOR UPDATE` row locks.
   - Verified in `WarehouseAcceptanceTest` that two concurrent PHP child processes racing to issue the last 10 cases (240 units) yield exactly 1 success and 1 failure with final balance `0` (never negative) and exact ledger agreement, alongside FEFO ordering (`2026-08-01` -> `2026-09-01` -> `2026-10-01`), FEFO guard refusal + supervisor override, `stock_ledger` immutability + `ledger:verify`, reserve/release + quarantine status change, and location/inter-branch transfers.

### 2026-12-14 — Module 05, Task 1: Replenishment (PUR-01)

1. **Replenishment Engine & Draft PO Generation**
   - `ReplenishmentSuggester` computes suggested cases per branch/SKU from Module 02 `product_branch_levels`, `available + in_transit` balances, `stock_ledger` average daily issues over a configurable lookback window (`BigDecimal`, no floats), `ReplenishmentPromotionProvider` (with `NoOpReplenishmentPromotionProvider` default for Module 12), and manual `replenishment_flags`.
   - `createDraftPo()` creates a numbered `draft` `PurchaseOrder` (`DocumentNumber::next('purchase_order', ...)`), snapshots current approved `price_components`, and records `SodActions::PO_PREPARE` for SoD Rule 1 enforcement in Task 2.

### 2026-12-14 — Module 05, Task 2: Purchase Orders & Bottler Confirmation (PUR-02 to PUR-05, PUR-11)

1. **PO Approval, SoD Rule 1 & Module 06 Receiving Contracts**
   - `PurchaseOrderService` enforces SoD Rule 1 (`PO_PREPARE`, `PO_CHECK`, `PO_APPROVE` must be 3 distinct users), computes exact `BigDecimal` totals (`total_ex_vat`, `total_incl_vat`) from approved Module 02 price components (with permission+reason-gated overrides), and requires `Owner/General Manager` approval when `total_incl_vat > large_order_value` or when any line exceeds `unusual_order_pct` (default 50%) above the SKU's historical branch average.
   - `assertUnorderedReceiptAllowed()` enforces a GM-approved `unordered_receipt` Deviation Log entry for Module 06 (Receiving), and `recordReceivingProgress()` advances `confirmed -> partly_received -> received`.
   - `PurchaseOrder` implements `App\Support\Contracts\Printable` (`documents::prints.purchase-order`) for Module 17.

### 2026-12-14 — Module 05, Task 3: Supplier Invoice Registration (PUR-06)

1. **Exact A–I Storage & Tolerance Acknowledgement Gate**
   - `SupplierInvoiceLineInput` accepts `Product|int` so `Purchasing` calls Module 02's `SupplierInvoiceCalculatorContract` without importing `Catalog\Models\Product`.
   - `SupplierInvoiceService::recompute()` stores both bottler-typed line totals and system-computed totals `A` through `I` (`payable = G - H`), computes `max_difference_amount` against `price_difference_tolerance`, and blocks `approve()` until Finance records an audited acknowledgement reason when above tolerance.

### 2026-12-14 — Module 05, Task 4: Three-Way Matching, Claims & Credit Notes (PUR-07, PUR-08)

1. **Module 06 Receiving Contract (`GoodsReceivedLookup`) & Mismatch Gate**
   - `GoodsReceivedLookup` ships with `NullGoodsReceivedLookup` as its documented default until Module 06 binds the real GRN lookup.
   - `ThreeWayMatcher` compares PO, GRN accepted, and invoiced quantities per SKU (enforcing SoD Rule 3 `SUPPLIER_INVOICE_MATCH`), and `SupplierInvoiceService::approve()` blocks approval whenever an unresolved quantity mismatch exists without a covering `Claim` or applied `CreditNote`.
   - `ClaimService::createFromDiscrepancy()` sets `deadline = delivery_date + claim_period_days` (default 7 days), and `NotifyExpiringClaimsJob` is scheduled daily at `08:00` (`routes/console.php`) to notify Finance and Operations ahead of expiring claim deadlines.

### 2026-12-14 — Module 05, Task 5: Supplier Payments, Ledger & Domain Events (PUR-09, PUR-10)

1. **Append-Only `supplier_ledger`, Payable `G - H` & SoD Rules 3/4**
   - `SupplierPaymentService` enforces `method IN (cash, bank, cheque)` (requiring `bank_account_id` + `transaction_ref` for bank/cheque), computes exact `amount_paid = G - H - appliedCreditNotes`, and enforces SoD Rule 3 (receiver cannot pay) and SoD Rule 4 (payment creator cannot approve).
   - `supplier_ledger` is append-only (Eloquent guards + MySQL/SQLite `BEFORE UPDATE`/`BEFORE DELETE` triggers), recording `invoice` (`credit = G`), `credit_note` (`debit`), `payment` (`debit = G - H`), and `withholding` (`debit = H`) so a fully paid invoice nets to `0.00`.
   - Dispatched all 4 after-commit domain events: `PurchaseOrderApproved`, `SupplierInvoiceRegistered`, `SupplierPaymentPaid`, and `ClaimCreated`.

### 2026-12-14 — Module 05, Task 6: Tests, Acceptance & Wrap-Up

1. **Full Module 05 Acceptance Suite (`PurchasingAcceptanceTest`)**
   - Verified all 6 required acceptance scenarios end-to-end: (1) PO totals from Module 02 price components + permission/reason-gated price overrides; (2) SoD Rule 1 on PO prepare/check/approve, `large_order_value` GM threshold, and SoD Rule 4 on payment create/approve; (3) exact Procedures Document bottler invoice (`1,448,720.71` payable, both typed and computed values stored, `0.03` within `tolerance_price_difference = 1.00` passing vs `50.00` requiring Finance reason); (4) 3-way matching on PO `1,650`/`450` vs GRN `1,644`/`446` blocking approval until claims exist for both SKUs; (5) `NotifyExpiringClaimsJob` firing `N` days before deadline and staying quiet outside the window; and (6) full manager lifecycle balancing `supplier_ledger` (`invoice` `G`, `credit_note`, `payment` `G - H - CN`, `withholding` `H`) to `0.00`.
   - Note: Module 05 Task 3 originally referenced `price_difference_tolerance` in `docs/DECISIONS.md`; the canonical key across `SettingsSeeder` and `SupplierInvoiceService` is `tolerance_price_difference`.

### 2026-12-14 — Module 06, Task 1: Reusable Checklists

1. **Reusable Morph-Linked Checklist Engine (`ChecklistServiceContract`)**
   - `checklist_templates` stores company-wide standards (`code`, `name`, `items` JSON with `{key, label, mandatory}`); `checklist_runs` is branch-scoped (`BelongsToBranch`, `Auditable`) and uniquely keyed by `(template_id, subject_type, subject_id)`.
   - `ChecklistServiceContract` returns `ChecklistStatusDTO` (not Eloquent models) so later modules (Housekeeping, Dispatch) can gate workflow transitions via `assertComplete()` without violating modular monolith boundaries.
   - `ChecklistTemplateSeeder` seeds `gate_pre_offload` and `pre_grn_sign` with the Procedures Document items (`seals_intact`, `documents_match`, `vehicle_clean`, `ppe_worn`, `forklift_operator_licensed`, `area_clear`).
   - Added `receiving.checklists.*` permissions in `RolesAndPermissionsSeeder` and granted view/create to `Security Officer`, `Storekeeper`, `Picker/Checker/Loader`, `Dispatcher`, and `Quality and Safety Officer` (plus full `receiving.*` for GM/Operations/Warehouse Managers).

### 2026-12-14 — Module 06, Task 2: Gate Log & Security Officer Field Screen

1. **Gate Admission & Pre-Offload Controls (`GateLogServiceContract`)**
   - `gate_logs` is numbered per branch via `DocumentNumber::next('gate_log', ...)` (`GTL` prefix added to `DocumentSequenceSeeder`), enforces `BelongsToBranch` and `Auditable`, and supports `client_uuid` idempotency.
   - `admit()` blocks moving from `arrived` to `admitted` unless both mandatory bottler delivery documents (`delivery_note` and `bottler_invoice`) are flagged `true` in `documents_received`.
   - `startOffloading()` enforces `ChecklistServiceContract::assertComplete('gate_pre_offload', $gateLog)` before allowing offloading to begin.
   - Exposed Sanctum-authenticated, idempotent `/api/field/v1/gate-logs` endpoints + `receiving.gate_log.arrive` offline command handler and the Vue 3 Security Officer PWA screen (`resources/field/views/GateLogView.vue` at `/field/gate`) with document & seal photo capture.


### 2026-12-14 — Module 06, Task 3: Blind-Count GRN, Quality, Returnables & Auto-Claims

1. **Server-Side Blind Count & Comparison Endpoint (`GoodsReceiptServiceContract`)**
   - `blindCountView()` and `GET /api/field/v1/goods-receipts/{id}/blind-count` strictly omit `ordered_qty` and `delivery_note_qty`; `GET /api/field/v1/goods-receipts/{id}/comparison` returns HTTP `409 Conflict` (`BlindCountNotCompletedException`) until `counted_qty` is saved on all lines.
   - Lines with remaining shelf life below `products.min_remaining_shelf_life_days` are flagged (`shelf_life_flagged = true`) and forced from `accept` to `quarantine`; any non-`accept` decision requires at least one REC-05 photo attachment on the line.
   - `compare()` automatically invokes `ClaimServiceContract::createFromDiscrepancy()` for shortages (`counted < delivery_note_qty`) and damaged/rejected/quarantined quantities, and sets `requires_supervisor_signoff = true` when total variance exceeds `tolerance_receiving`.
   - Unordered receipts (`is_unordered = true`) require `po_id = null` and a GM-approved `unordered_receipt` entry in `deviation_logs`.
   - Defined `App\Modules\Empties\Contracts\BottlerEmptiesRecorder` + `NullBottlerEmptiesRecorder` (bound in `EmptiesServiceProvider`) so Module 08 replaces the ledger writer cleanly without modifying `Receiving`.


### 2026-12-14 — Module 06, Task 4: Sign-Offs, GRN Stock Posting & Real GoodsReceivedLookup

1. **Sign-Offs, Checklists & SoD Posting Gate (`SignoffServiceContract`, `GrnPostingServiceContract`)**
   - `document_signoffs` captures `driver` (name typed + ticked), `storekeeper`, `gate_officer`, and `supervisor` (when `requires_supervisor_signoff = true`) using `password_reentry` (verified via `Hash::check`) or `confirmation_pin` (4–8 digits). `GoodsReceipt` implements `Printable` (`documents::prints.goods-receipt`) for Module 17 wet-signature copies.
   - `GoodsReceiptService::createDraft()` enforces SoD Rule 2 (`GRN_CREATE` on `po:{id}`), blocking the PO preparer from creating its GRN. `GrnPostingService::post()` explicitly blocks `Finance/Accountant` from posting GRNs.
   - `GrnPostingService::post()` requires both `gate_pre_offload` and `pre_grn_sign` checklists plus all sign-offs, creates `batches`, receives accepted cases as `available` and damaged/quarantined cases as `quarantine` in the branch `quarantine` zone via `StockServiceContract::receive()`, updates PO progress (`partly_received`/`received`), and dispatches `GoodsReceiptPosted` after commit.
   - Bound `Purchasing\Contracts\GoodsReceivedLookup` to `ReceivingGoodsReceivedLookup` (replacing `NullGoodsReceivedLookup`) so Module 05 three-way matching reads real posted GRN accepted quantities.
   - Scheduled `NotifyOverdueGrnsJob` hourly (`routes/console.php`) to alert branch supervisors when an unposted GRN exceeds `grn_post_deadline_hours`.


### 2026-12-14 — Module 06, Task 5: Putaway Suggester, QR Pallet Labels & Forklift Licence Contract

1. **Putaway Optimization & Override Governance (`PutawaySuggesterContract`, `OperatorLicenceCheck`)**
   - `PutawaySuggester::suggestForGrn()` scores active `main`/`sub_main` locations by free capacity, same SKU+batch consolidation, 30-day SKU issue velocity (`pick_priority` near dispatch bay), and older-batch accessibility, and generates structured QR pallet label payloads (`PutawayTask` implements `Printable` with `documents::prints.pallet-label`).
   - `confirmPutaway()` requires an `override_reason` whenever the storekeeper chooses a location other than `suggested_location_id`, checks `OperatorLicenceCheck::assertLicensed()` for the forklift operator, and transfers stock atomically via `StockServiceContract::transfer()`.
   - `OperatorLicenceCheck` ships with `PermissiveOperatorLicenceCheck` as its documented default until Module 14 (HR) binds the real licence check.


### 2026-12-14 — Module 06, Task 6: Back-Office & Field PWA Receiving Screens + Offline Counting Sync

1. **GRN Detail Screen & Mobile-First Field PWA Workflows**
   - Upgraded `GoodsReceiptResource` infolist with Count & Comparison (hidden while `draft`), Returnables Balance, Sign-Offs, and Linked Supplier Claims linking directly to `/admin/claims`.
   - Added `goods_receipt_lines.client_uuid` (unique nullable UUID) and `GrnBlindCountCommandHandler` (`receiving.grn.blind_count`) so offline-queued blind counts sync idempotently per GRN line UUID without overwriting already-counted lines.
   - Built mobile-first Vue 3 PWA screens: `NumericKeypad.vue`, `ReceivingCountView.vue` (`/field/receiving`), and `PutawayView.vue` (`/field/putaway`), wired into `HomeView.vue` and `router/index.js`, backed by `/api/field/v1/goods-receipts` and `/api/field/v1/putaway-tasks/*`.


### 2026-12-14 — Module 06, Task 7: Tests, Acceptance & Wrap-Up

1. **Full Module 06 Acceptance Suite (`ReceivingAcceptanceTest`)**
   - Verified all 7 required acceptance scenarios end-to-end: (1) PO/DN Coke `1,650` (6 damaged → `1,644` available, `6` quarantine, damage claim) + Fanta `450` (`446` counted → `446` available, shortage claim of `4`), updating PO status, real `GoodsReceivedLookup`, and putaway suggestions; (2) blind-count HTTP `409` before `counted_qty` is saved with zero expected quantities exposed; (3) checklist, sign-off, and double-posting blocks; (4) short shelf-life line defaulting to `quarantine` with mandatory REC-05 photo; (5) unordered GRN rejected without GM deviation and posted + flagged `is_unordered = true` with approval; (6) `NotifyOverdueGrnsJob` quiet at 3h59m and firing at 4h; and (7) SoD blocking PO preparer from creating GRN and Finance from posting GRN.


### 2026-12-14 — Module 07, Task 1: Stock Counting Programme (`CountPlannerContract`)

1. **Scheduled & Manual Count Planning (`count_sessions`, `count_lines`)**
   - `count_sessions` is branch-scoped (`BelongsToBranch`, `Auditable`) and numbered via `DocumentNumber::next('stock_count', ...)` (`CNT`); `count_lines` keeps `system_units = null` until physical counting is completed.
   - `CountPlanner::planDailySpotCount()` ranks active sellable SKUs by 30-day net issue volume from `stock_ledger` and landed cost from `price_components` (`BigDecimal`), selecting at least 10 fast movers plus all high-value items (`>= high_value_sku_cost`, default `600.00` ETB).
   - `planWeeklySectionCount()` rotates deterministically through active warehouse zones; `planMonthlyFullCount()` covers finished goods and empties zones and strictly enforces a `Finance/Accountant` or `Quality and Safety Officer` witness.
   - Scheduled `RunScheduledCountPlannerJob` in `routes/console.php` (daily `06:00` spot counts, Mondays `06:15` weekly zone rotation) and added `CountSessionResource` (`/admin/count-sessions`).


### 2026-12-14 — Module 07, Task 2: Blind Count Rules, SoD Rules 5 & 6 & 24h Variance Investigations

1. **Blind Counting, Second-Person Recount & Investigations (`BlindCountServiceContract`)**
   - `blindSheetPayload()` and `GET /api/field/v1/count-sessions/{id}/blind-sheet` strictly omit `system_units` and `variance_units`.
   - `submitCount1()` enforces witness != counter and SoD Rules 5 (`PICK_COUNT`) & 6 (`COUNT_PERFORM`); `enterSystemQuantities()` enforces SoD Rule 6 (`COUNT_VIEW_SYSTEM_QTY`), blocking the counter from viewing or entering system quantities, and computes `variance_units = counted - system`.
   - Any variance exceeding `tolerance_count` forces a second-person recount (`recounter_id !== counter_id`, validated against Module 03 active `stock_count` reason codes `A`–`G`) and opens an `Investigation` (`due_at = created + 24h`), monitored hourly by `NotifyDueInvestigationsJob`.


### 2026-12-14 — Module 07, Tasks 3–8: Adjustments, Alerts/KPIs, Quarantine/Destruction/Recall, Housekeeping, Screens & Acceptance Wrap-Up

1. **Stock Adjustments (`AdjustmentServiceContract`, `StockAdjustmentPosted`)**
   - `adjustment_requests` and `adjustment_request_lines` value variances from Module 02 landed cost (`price_components`), require GM approval above `adjustment_gm_limit`, enforce 3-way SoD (requester ≠ approver ≠ poster, and counter cannot post), write to `StockService`, and dispatch `StockAdjustmentPosted` after commit.
2. **Alerts & Monthly KPI Snapshots (`WarehouseAlertAndKpiServiceContract`, `kpi_snapshots`)**
   - Scheduled weekly near-expiry alerts (`near_expiry_days` 30 & 15 days to Sales Manager), monthly low/overstock level reviews, and monthly `kpi_snapshots` (`count_accuracy_pct` and `breakage_rate_pct`) for Module 16 dashboards.
3. **Quarantine, Destruction Certificates, Nightly Expiry Hold & Batch Recall (`QuarantineAndRecallServiceContract`)**
   - `quarantine_cases` requires `Quality and Safety Officer` (or GM) to decide `restock` (refuses expired/blocked batches), `claim` (auto-creates supplier claim), or `destroy` (opens `DestructionCertificate`).
   - `destruction_certificates` requires two distinct authorised witnesses and writes stock to `written_off` (`Printable` for Module 17). `MoveExpiredStockToHoldJob` runs nightly at `00:30` to isolate expired available stock into `expired_hold` with alerts. `recallBatch()` blocks the batch, quarantines remaining stock, and traces affected customers/routes/documents in `stock_ledger`.
4. **Daily Housekeeping & Screens (`HousekeepingServiceContract`, Field PWA)**
   - Reuses Module 06's `ChecklistServiceContract` with the seeded `daily_housekeeping` template (`cleanliness`, `temperature_and_ventilation`, `leaks`, `pests`), supervisor sign-off, and daily `CheckMissingHousekeepingJob` alert.
   - Added Filament resources (`AdjustmentRequestResource`, `QuarantineCaseResource`, `DestructionCertificateResource`, `HousekeepingLogResource`) and Field PWA views (`StockCountView.vue` at `/field/count`, `QuarantineCaptureView.vue` at `/field/quarantine`), verified end-to-end in `WarehouseOperationsAcceptanceTest`.


### 2026-12-14 — Module 08, Task 1: Empties Ledger, Depot Stock & Party Balance Model

1. **Append-Only Component Ledger & Empty-Case Expansion (`EmptiesLedgerServiceContract`)**
   - `empties_ledger` is append-only at both Eloquent (`ImmutableDocumentException`) and database trigger levels (`BEFORE UPDATE`/`BEFORE DELETE` for SQLite and MySQL/MariaDB), tracking `party_type` (`customer|bottler|van|warehouse`), `returnable_item_id`, `condition` (`good|damaged|foreign|broken`), `qty_delta`, and `value_delta` using the effective deposit in force (`good` and `damaged` carry effective deposit; `foreign` and `broken` carry `0.00` deposit credit).
   - `empties_stock` maintains separate row-locked accounts for bottles, crates, and pallets in the depot's empties area.
   - `recordEmptyCaseSkuMovement()` expands empty-case SKUs and returnable products into bottle and crate rows via Module 02 `returnable_links`; PET products (`is_returnable = false` with no links) never create returnable rows.
   - `partyBalance()` reports customer and bottler balances simultaneously in components, equivalent complete cases + loose components (via `empty_case_product_id`), and ETB at the current effective deposit, surfaced in `EmptiesBalancesPage` (`/admin/empties-balances`).


### 2026-12-14 — Module 08, Task 2: Empties Receipts, Warehouse Sort & Dual Bottler Sign-Offs

1. **Source vs Warehouse Recount, Sort Gate & Damaged Credit Mode (`EmptiesReceiptServiceContract`)**
   - `empties_receipts` is numbered per branch via `DocumentNumber::next('empties_return', ...)` (`EMP`), snapshots `deposit_per_unit` and `balance_before` at creation, and snapshots `balance_after` on posting.
   - `recordWarehouseRecountAndSort()` records `count_difference = recounted - source`, requires `qty_good + qty_damaged + qty_foreign + qty_broken === qty_recounted_at_warehouse`, rejects `foreign` and `broken` with `0.00` credit, and credits `damaged` according to `damaged_empties_credit_mode` (`none` = 0%, `partial`/`reduced` = configurable rate defaulting to 50%, `full` = 100%).
   - `post()` blocks posting until sort is complete, and for `reference_type = to_bottler` enforces joint signatures from both parties (`driver` + `storekeeper`/`supervisor`/`gate_officer`) in `document_signoffs`.


### 2026-12-14 — Module 08, Task 3: Cross-Module EmptiesService & Real BottlerEmptiesRecorder

1. **Cross-Module Facade (`EmptiesServiceContract` / `EmptiesService`)**
   - `issueWithSale()` increases account customer balances by returnable cases sent out and returns exact deposit ETB; walk-in customers create zero ledger rows while still returning the deposit ETB to charge on the invoice; PET products contribute `0.00` and zero ledger rows.
   - `creditReturn()` returns credit ETB for good empties, increases depot `empties_stock`, and reduces account customer balances (no customer ledger rows for walk-ins).
   - `balance()` returns `EmptiesPartyBalanceDTO` (components, equivalent cases + loose, ETB at current deposit); `settleInCash()` settles an account customer's empties balance in cash (`charge_customer` | `payout_customer`) at current deposit with mandatory `empties.empties_returns.approve` manager authorization and an `empties_cash_settlement` audit log entry.
2. **Real `BottlerEmptiesRecorder` Binding (`RealBottlerEmptiesRecorder`)**
   - Replaced `NullBottlerEmptiesRecorder` binding in `EmptiesServiceProvider` with `RealBottlerEmptiesRecorder`, recording returnables received with bottler deliveries (`+`) and empties sent back (`-`) in `empties_ledger` so Module 06 GRNs automatically maintain the running bottler balance (`owed before + received - sent back`).


### 2026-12-14 — Module 08, Task 4: Weekly Reconciliation, Monthly Empties Count Integration & Field PWA

1. **Weekly Reconciliation & Investigation Trigger (`EmptiesReconciliationServiceContract`, `RunWeeklyEmptiesReconciliationJob`)**
   - Added `empties_reconciliation_runs` and scheduled `RunWeeklyEmptiesReconciliationJob` (Mondays 06:30) to compute opening balance, bought returnables (posted GRN full-goods cases × `returnable_links.qty_per_case`), delivered to customers, collected from customers and vans, returned to bottler, expected vs actual closing balance, and `variance_pct`.
   - When `abs(variance_pct) > empties_variance_pct` (default `1%`), Module 08 opens an investigation in Module 07 via the new `InvestigationServiceContract` (owned by Module 07) assigned to the `Operations Manager`.
2. **Monthly Full Count Integration (`depotCountLines`, `adjustFromCount`)**
   - Added nullable `returnable_item_id` to `count_lines` and `adjustment_request_lines` (`Warehouse` additive migration). `CountPlanner::planMonthlyFullCount()` appends depot empties area lines via `EmptiesServiceContract::depotCountLines()`, `BlindCountService` compares them against `empties_stock` while keeping the count strictly blind, and `AdjustmentService` posts empties variances through `EmptiesServiceContract::adjustFromCount()`.
3. **Filament & Field PWA Screens**
   - Added `EmptiesReconciliationRunResource` (`/admin/empties-reconciliation-runs`), a manager-gated **Settle Balance in Cash** action on `EmptiesBalancesPage`, and the Field PWA `EmptiesSortView.vue` (`/field/empties`) backed by idempotent `/api/field/v1/empties-receipts*` endpoints.


### 2026-12-14 — Module 08, Task 5: Acceptance Verification & Wrap-Up

1. **Module 08 Acceptance Suite (`EmptiesAcceptanceTest`)**
   - Verified all Module 08 acceptance criteria end-to-end: bottler 2,100 received / 1,800 returned (+300 cases in bottles/crates + pallets + ETB + branch isolation), customer 10 issued / 6 returned (4 cases = 4 × deposit), broken & foreign rejected at `0.00` credit, damaged credit across all 3 `damaged_empties_credit_mode` settings (`none`, `partial`, `full`), recount differences stored & posting blocked before sort, PET & walk-in zero-balance rules, weekly reconciliation under vs over `1%` threshold (Operations Manager Investigation), and dual-layer `empties_ledger` immutability (Eloquent + DB triggers).


### 2026-12-14 — Module 09, Task 1: Depot Sales Tables & Models

1. **Depot Sales Schema (`2026_12_14_000060_create_depot_sales_tables.php`)**
   - Added `queue_tickets`, `sales_orders`, `sales_order_lines` (`unit_price_pre_vat DECIMAL(18,4)`, `price_source`: `tier|fixed|standard`, nullable `promotion_id` without hard FK since promotions arrive later), `sales_invoices` (`PostableDocument`, `Printable`, `channel`: `depot|delivery|van_credit`, `fs_number`, three-part totals), `sales_invoice_lines` (`goods|deposit|empties_credit`), `payments` (`cash|bank|cheque|prepaid|credit` — mobile money rejected at model guard), `payment_allocations`, `gate_passes` (release header for Module 10), and `day_closings` (linked to `checklist_runs`).
   - All transactional tables carry `branch_id` with `BelongsToBranch` scoping and `Auditable` logging; `SalesPolicy` registered in `SalesServiceProvider`.


### 2026-12-14 — Module 09, Task 2: Depot Sales Flow, Credit Gate, Extension Contracts & Day Closing

1. **Counter Sales Flow (`DepotSalesServiceContract`, `CreditPolicyContract`, `DayClosingServiceContract`)**
   - Implemented the full 12-step counter sales workflow: check-in (walk-in ID required), customer check (status, credit, empties balance, active promotions), FEFO-reserved order entry with non-editable `PriceResolverContract` prices & price dispute notifications, empties return (broken/foreign rejected, good credited via `EmptiesService`), 3-line invoice (full goods + `DepositResolverContract` deposit - empties credit + `fs_number`), payment (`cash|bank|cheque|prepaid|credit`, Finance bank confirmation, `allow_unconfirmed_bank_release` manager exception), credit gate (blocks non-active/over-limit/overdue accounts, different-user manager exception), release (`PickListFactory`, `CollectorGuard`, customer signoff, FEFO stock issue, invoice posting, empties balance update, `GatePass`), paid-but-uncollected hourly alerts (`NotifyUncollectedOrdersJob`), SoD Rule 9 void/reversal, and SoD Rule 7 `day_closing` checklist + supervisor co-sign.
2. **Extension Contracts & Domain Events**
   - Defined `PromotionApplier` (default `NullPromotionApplier` for Module 12), `PickListFactory` (default `DefaultPickListFactory` honoring `demo_instant_dispatch` for Module 10), and `CollectorGuard` (default `DefaultCollectorGuard` checking `authorised_collectors` + ID check tick).
   - Dispatched `SalesInvoicePosted`, `PaymentReceived`, `PaymentConfirmed`, `SaleReleased`, and `DayClosed` implementing `ShouldDispatchAfterCommit`.


### 2026-12-14 — Module 09, Task 3: Depot Sales Back-Office Screens & Printable Payloads

1. **Filament Back-Office Screens (`Sales` Group)**
   - Added `CashierPosPage` (`/admin/cashier-pos` — barcode/keyboard fast lookup, payment capture, uncollected orders), `SalesOrderResource` (Order Desk with counter order entry, price dispute, invoice creation, release), `SalesInvoiceResource` (searchable `fs_number`, three-line totals), `BankConfirmationQueuePage` (`/admin/bank-confirmation-queue` — Finance one-click statement confirmation), and `DayClosingResource` (Supervisor day closing with 6-item checklist & SoD Rule 7 co-sign).
   - Implemented `Printable` (`printTemplate()`, `toPrintData()`) on both `SalesInvoice` and `GatePass` for Module 17 printing.


### 2026-12-14 — Module 09, Task 4: Acceptance Verification, Idempotent Order API & Wrap-Up

1. **Idempotent Field Order API & Fixed/Quantity Tier Mapping**
   - Added `POST /api/field/v1/sales-orders` (`FieldSalesOrderController`, `auth:sanctum` + `idempotent` middleware) so repeated order commands with the same `Idempotency-Key` create exactly one `SalesOrder`.
   - Mapped `PriceResolver` `tierUsed` (`customer_tier:*` -> `fixed`, `qty_tier:*` -> `tier`, otherwise `standard`) on `SalesOrderLine::$price_source` and hydrated `tier_code` from `price_lists` when `customer.price_tier_id` is set.
2. **Module 09 Acceptance Suite (`DepotSalesAcceptanceTest`)**
   - Verified the worked invoice (`10 × 765.00 = 7,650.00` goods + `7,500.00` deposit - `4,500.00` empties credit = `10,650.00` net due; account owes 4 cases / `3,000.00` ETB; walk-in has zero balance), quantity & fixed price tiers, credit gate & audited manager exception, unconfirmed bank payment block + Finance confirmation + audited `allow_unconfirmed_bank_release` exception, FEFO early-batch reservation & SoD Rule 9 void release, SoD Rule 7 day closing with cash variance, and idempotent order API.


### 2026-12-15 — Module 10, Task 1: Pick Lists, FEFO Route Sorting, Multi-Drop Order, Short-Pick & SoD Rule 5 Verification

1. **Module 10 Placement & Boundary-Safe Contracts**
   - Placed Module 10 (`WHS-13` to `WHS-16`) inside `App\Modules\Warehouse` alongside `FefoAllocator`, `StockService`, and warehouse locations/batches.
   - Updated `Sales\Contracts\PickListFactory::createForOrder()` to accept `Sales\DTOs\SalesOrderPickRequestDTO` instead of `SalesOrder` model, and added `DepotSalesServiceContract::adjustForShortPick()` so `Warehouse` interacts with `Sales` strictly through `Contracts/` and `DTOs/` (zero `Models`/`Services` cross-imports).
2. **Pick Lists (`pick_lists`, `pick_lines`, `PickListService`, `RealPickListFactory`)**
   - `PickListService::createPickList()` allocates FEFO via `FefoAllocatorContract` and sorts lines by `location_path` (`zone_code/pick_priority/location_code`) for one-pass picking; `loadOrderLines()` sorts by `drop_sequence DESC` so multi-drop trucks load the last drop first.
   - Short-picks require `S|D|L|O` reason code, call `DepotSalesServiceContract::adjustForShortPick()` for depot orders (with audit log & Order Desk notification), or notify Dispatcher/Warehouse Manager for van loads and transfers.
   - `verifyPick()` enforces SoD Rule 5 (`picker_id !== verifier->id` + `SodActions::PICK_VERIFY`), `markLoaded()` blocks until `verified`, and `releasePickList()` consumes reserved stock (`StockStatus::RESERVED` -> issued). Bound `RealPickListFactory` to `Sales\Contracts\PickListFactory`.


### 2026-12-15 — Module 10, Task 2: Load-Out, Dispatch Sheets & `VanLoadReleased`

1. **Dispatch Sheets & Joint Loading Sign-Off (`dispatch_sheets`, `DispatchSheetServiceContract`)**
   - Added `dispatch_sheets` (`BelongsToBranch`, `Auditable`, `Printable`) supporting `van_load`, `delivery`, `depot_pickup`, and `stock_transfer` with plate string `vehicle_id` (until Module 15), ordered `drops` JSON, `seal_no`, `opening_full_goods`, `empties_issued`, and `space_kept_for_returns`.
   - Seeded the 5-item `dispatch_loadout` checklist template in `ChecklistTemplateSeeder` and enforced joint sign-offs in `document_signoffs` (storekeeper + driver/salesman, or storekeeper + customer delivery-note signature on `depot_pickup`).
   - Dispatched `App\Modules\Warehouse\Events\VanLoadReleased` (`ShouldDispatchAfterCommit`) on van load dispatch so Module 11 initializes opening van stock and empties.


### 2026-12-15 — Module 10, Task 3: Gate-Out, Pre-Trip Inspection Gate & `DispatchGateway`

1. **Extended `gate_passes` & `VehicleInspectionGate`**
   - Extended `gate_passes` (`2026_12_15_000072_extend_gate_passes_for_dispatch_and_gate_out.php`) with `dispatch_sheet_id`, `qr_token`, `driver`, `load_summary`, `released_at`, `odometer_out`, `odometer_in`, `security_user_id`, and `inspection_checklist_run_id`.
   - Defined `VehicleInspectionGate` (default `DefaultVehicleInspectionGate` backed by the 6-item `pre_trip_inspection` checklist: `tyres`, `lights`, `brakes`, `tarp`, `fuel`, `cleanliness`; failed inspection blocks gate-out; Module 15 enriches with fleet data).
2. **Real `DispatchGateway` & Field PWA Gate-Out Screen**
   - Defined `Sales\Contracts\DispatchGateway` + `Sales\DTOs\GatePassDTO` and bound `Warehouse\Services\RealDispatchGateway` in `WarehouseServiceProvider`.
   - `gateOut()` enforces `VehicleInspectionGate::assertPassed()`, matches vehicle/driver/load (raising a management alert and blocking release on any mismatch), issues reserved stock via `StockService`, marks depot orders `released`, and dispatches `SaleReleased` (depot) or `VanLoadReleased` (van).
   - Added Field PWA `GateOutView.vue` (`/field/gate-out`) and `/api/field/v1/gate-passes/*` endpoints (`FieldGateOutController`).


### 2026-12-15 — Module 10, Task 4: Picking, Loading & Dispatch Screens (Field PWA & Filament)

1. **Field PWA Picking, Checking, Loading & Gate-Out Screens**
   - Added `FieldPickListController` (`/api/field/v1/pick-lists`, idempotent `.../pick`, `.../verify`, `.../load`) and mobile Vue screens `PickerView.vue` (`/field/pick` with offline queue fallback & short-pick reason sheet), `CheckerView.vue` (`/field/verify`), and `LoaderView.vue` (`/field/load` displaying last-drop-first sequence), alongside `GateOutView.vue` (`/field/gate-out`).
2. **Back-Office Filament Screens**
   - Added `PickListResource` (filterable board by status), `DispatchSheetResource` (list + detail infolist), and `GatePassHistoryPage` (outbound gate pass & odometer history).


### 2026-12-15 — Module 10, Task 5: Acceptance Verification & Wrap-Up

1. **Module 10 Acceptance Suite (`DispatchAcceptanceTest`)**
   - Verified end-to-end: FEFO allocation + `location_path` route sorting + 3-drop reverse loading order (`[3, 2, 1]`), SoD Rule 5 (picker cannot verify own pick; second user verifies; loading blocked before verification), short-pick reason `D` adjusting depot sales invoice via Module 09 contract + notifying Order Desk (missing reason rejected), incomplete `dispatch_loadout` checklist & failed/missing `pre_trip_inspection` blocking gate-out, security load mismatch blocking gate-out with alert, idempotent gate-out posting stock issue exactly once, and van load release emitting `VanLoadReleased` with exact opening full goods and empties counts.


### 2026-12-15 — Module 11, Task 1: Van & Delivery Sales Tables and Models

1. **Van & Delivery Schema (`2026_12_15_000080_create_van_and_delivery_tables.php`)**
   - Created `trips`, `trip_load_lines` (with `derivedSoldUnits()` implementing Decision D13), `trip_empties_lines`, `trip_breakages`, `trip_expenses`, `trip_incidents`, `trip_settlements` (`PostableDocument`, `Printable`), `credit_sale_declarations`, and `delivery_orders`.
   - Registered `VanPolicy` across all branch-scoped models in `VanServiceProvider`.


### 2026-12-15 — Module 11, Task 2: Van Daily Flow, LoadSuggester & `VanLoadReleased` Sync

1. **Daily Flow Tables & Services (`LoadSuggesterContract`, `VanTripServiceContract`)**
   - Added `trip_transfers` (`van_topup|midday_return|backup_van_transfer`), `trip_bank_deposits` (same-day banking on `van_cash_limit` alerts), and `trip_field_notes` (`price_dispute|lost_sale|outlet_visit` — keeping optional outlet visits decoupled from settlement math).
   - `LoadSuggester` averages derived sold cases per route & weekday from past `settled`/`signed` trips. `VanTripService::requestTrip()` blocks starting a new trip until the vehicle's and salesman's previous trip is `signed`.
   - `SyncOpeningLoadOnVanLoadReleased` subscribes to `Warehouse\Events\VanLoadReleased` to populate `trip_load_lines.opening_units`, `trip_empties_lines.opening_qty`, `dispatch_sheet_id`, and transition the trip to `on_route`.


### 2026-12-15 — Module 11, Task 3: Van Settlement Engine (Decision D13)

1. **Derived-Quantity Settlement & Contract-Only Cross-Module Integration**
   - `VanSettlementService` computes derived sold units per SKU (`opening + topups - midday_returns - breakage - return_count`), resolves `'van'` channel prices (incl. VAT) via `PriceResolverContract`, calculates deposit on sold returnables via `DepositResolverContract`, credits counted good empties (plus damaged per `damaged_empties_credit_mode`; foreign/broken = `0.00`), deducts approved expenses (`within_cap` or `approved_by != null`) and declared credit sale nets, and adds collections of old debts to derive exact `expected_cash`.
   - `declareCreditSale()` creates a posted `channel = 'van_credit'` invoice via `DepotSalesServiceContract::createVanCreditInvoice()` and updates the customer's empties balance via `EmptiesServiceContract`, dispatching `CreditSaleDeclared`.
   - `settleAndSign()` enforces SoD Rule 8 (salesman cannot sign as storekeeper, cashier, or supervisor), requires supervisor co-sign when cash or bank variance exceeds `tolerance_van_cash`, records `shortage_recoveries` + dispatches `ShortageRecoveryRequested` (governed by `van_shortage_policy`) on shortages, opens a Module 07 `Investigation` on surpluses, posts the immutable `TripSettlement`, marks `trips.status = 'signed'`, and dispatches `TripSettled`.
2. **Open Owner Confirmation Required — Informational Empties Variance Rule**
   - The informational empties variance calculation (`expected_empties = sold_returnable_cases × empties_expected_ratio [default 1.0] - cases owed by declared credit customers`, compared against counted good empties) is implemented as a non-blocking informational check in `trip_settlements.variances.informational_empties`. **Action required: the owner must confirm this informational empties variance rule and default `empties_expected_ratio` (`1.0`) before go-live.**


### 2026-12-15 — Module 11, Task 4: Van Field PWA & Cashier Settlement Screens

1. **Idempotent Field Van API & Server-Wins Conflict Resolution**
   - Added `/api/field/v1/van/trips*` (`FieldVanController`) backed by `IdempotencyService` (`client_uuid`) so offline-queued and retried salesman/storekeeper commands never double-post.
   - Whenever client-submitted opening counts or expected totals differ from authoritative server calculations, server totals win and differences are returned in `conflicts[]` (`resolution = 'server_wins'`) for display in `VanTripView.vue` (`/field/van-trip`) and `VanStorekeeperView.vue` (`/field/van-storekeeper`).
2. **Back-Office Cashier Settlement Page**
   - Added `VanSettlementPage` (`/admin/van-settlement`) showing the line-by-line Decision D13 derived-quantity and expected-cash formulas, credit sale declaration form, variance review, and supervisor co-sign / SoD Rule 8 posting.


### 2026-12-15 — Module 11, Task 5: Acceptance Verification & Wrap-Up

1. **Module 11 Acceptance Suite (`VanAcceptanceTest`)**
   - Verified the exact worked Coke 300ml settlement (`100 + 20 - 0 - 2 - 15 = 103` sold cases; `sales_value 72,615.00`, `deposit_on_sold 77,250.00`, `empties_credit 67,500.00`, `declared_credit_net 14,550.00`, `approved_expenses 500.00`, `collections 2,000.00` => `expected_cash 69,315.00`, `counted_cash 69,215.00` => `variance -100.00`), customer empties balance rising by `+10` cases, and `ShortageRecoveryRequested` dispatch.
   - Verified unsigned previous trip blocking, SoD Rule 8 (salesman cannot sign as cashier), expense-above-cap flagging, cash-above-limit alerting, idempotent offline `return-count` replay, and HTTP 422 rejection of out-of-order `return-count` / `sign` commands with explicit reasons.


### 2026-12-15 — Module 12, Task 1: Credit Control, Auto-Blocking & Account Reviews

1. **Enriched `CreditPolicyContract` & Single-Use `credit_exceptions`**
   - `CreditServiceProvider` binds `Sales\Contracts\CreditPolicyContract` to `Credit\Services\EnrichedCreditPolicy`.
   - `EnrichedCreditPolicy::check()` blocks walk-ins with a clear cashier message, computes `openExposure + newAmount` against `customers.credit_limit`, instantly sets `customers.credit_blocked_at` whenever an unpaid posted invoice is past `terms_days`, and honours/consumes single-use approved `credit_exceptions`.
   - `CreditControlService::approveException()` enforces SoD (requester cannot approve) and clears `credit_blocked_at`; `credit:evaluate` nightly command and `unblockOnPayment()` keep `credit_blocked_at` synchronized.
   - Added `customers.next_review_date` / `last_reviewed_at` and `AccountReviewPage` (`/admin/credit-account-reviews`) for periodic account review tracking.


### 2026-12-15 — Module 12, Task 2: Collections, Cheque Register, Prepaid Ledger & Collector Verification

1. **Old-Debt Receipts, Cheque Register & Prepaid Ledger**
   - `CollectionService` records cash, bank (`unconfirmed -> confirmed` by Finance), and cheque receipts, allocating to oldest open invoices (`posted_at ASC, id ASC`) by default and requiring `allocation_reason` for manual allocations.
   - `cheques` tracks `received -> deposited -> cleared | bounced`; `bounceCheque()` deletes `payment_allocations`, marks the payment `reversed` (recreating the invoice debt), and sets `customers.credit_blocked_at`.
   - `customer_prepaid_entries` is an append-only ledger guarded by `ImmutableDocumentException`; `PrepaidLedgerService::draw()` locks the latest row and refuses any negative balance.
   - `CollectionService::activeCollectors()` exposes the customer's named active collectors list alongside `Sales\Contracts\CollectorGuard` (which enforces the ID check tick at release).


### 2026-12-15 — Module 12, Task 3: Aging, Customer Statements & Scheduled Reminders

1. **Aging Buckets, Statements & SMS Interface**
   - `AgingStatementService::aging()` classifies open posted invoices into `current`, `1-30`, `31-60`, `61-90`, and `over 90` days past due (`posted_at + terms_days`) by branch and customer with invoice-level drill-down.
   - `AgingStatementService::statement()` combines invoices, receipts, cheques, and the customer's empties balance (in cases and ETB via `EmptiesServiceContract`).
   - Added `credit:send-reminders` command notifying `Finance/Accountant` for overdue accounts and `SmsGatewayContract` with documented default `NullSmsGateway`.


### 2026-12-15 — Module 12, Task 4: Customer Returns Through Quarantine (CUS-07)

1. **Returns Window, Supervisor SoD, Quarantine Intake & Post-Decision Credit Note**
   - `CustomerReturnService` enforces `returns_window_hours` (default `48`), mandatory `evidence_attachments`, and SoD (`created_by !== supervisor_id`) on approval.
   - `receiveIntoQuarantine()` receives returned stock into the branch's `returns` zone and opens a Module 07 `QuarantineCase` (`source = 'customer_return'`) via `QuarantineAndRecallServiceContract`.
   - `issueCreditNote()` is blocked until the Quality & Safety Officer records a decision (`restock|claim|destroy`), then credits either the customer's invoice balance (via `payment_allocations`) or the `customer_prepaid_entries` ledger.


### 2026-12-15 — Module 12, Task 5: Promotions Engine

1. **Non-Stacking Best-for-Customer Promotion Engine (`PromotionEngineContract`)**
   - Created `promotions` supporting `percent_discount`, `free_cases` (buy N get M), and `fixed_price` rules with `product_scope`, `customer_scope`, `priority`, and `stackable = false` default.
   - `PromotionEngine::evaluateLines()` selects the single highest-benefit promotion per line (non-stacking) and emits zero-price `free_goods_lines` (`price_pre_vat = 0.0000`, `moves_stock = true`, `charges_deposit = true`) for `free_cases` promotions.
   - `PromotionEngine::activePromotionsFor()` exposes read-only active promotions to van salesmen, cashiers, and sales reports.


### 2026-12-15 — Module 12, Task 6: Back-Office Credit, Collections, Aging, Returns & Promotions Screens

1. **Filament Pages Registered Under `Credit` Navigation Group**
   - Added `CollectionsAndChequesPage` (`/admin/credit-collections`), `AgingAndStatementsPage` (`/admin/credit-aging-statements`), `CustomerReturnsPage` (`/admin/credit-returns`), and `PromotionsManagerPage` (`/admin/credit-promotions`) alongside `AccountReviewPage` (`/admin/credit-account-reviews`).


### 2026-12-15 — Module 12, Task 7: Acceptance Verification & Wrap-Up

1. **Module 12 Acceptance Suite (`CreditAcceptanceTest`)**
   - Verified end-to-end: credit exposure & limit-change SoD, instant overdue blocking & payment unblocking, single-use credit exceptions, oldest-first allocation (`5,000` across `3,000` + `4,000` -> `3,000` + `2,000`, `2,000` remaining), bounced cheque debt restoration & blocking, aging buckets (`10`, `40`, `75`, `100` days overdue), 47h/49h customer return window & post-quarantine credit note gating, and non-stacking best-for-customer promotions (`Buy 10 Get 1 Free` applying once per 10 without stacking with 5% discount).


### 2026-12-15 — Module 13, Task 1: Core Double-Entry Accounting

1. **Append-Only Double-Entry Ledger & Chart of Accounts**
   - Created `accounts`, `cost_centres` (`depot|van|delivery|admin`), `fiscal_years`, `fiscal_periods` (`open|closed|locked`), `journals`, and `journal_lines`.
   - Enforced `debits = credits > 0` at both `JournalService` (`BigDecimal` + `Rounding::money()`) and MySQL/MariaDB `CHECK` constraint levels; `Journal` and `JournalLine` are append-only (`ImmutableDocumentException`) with corrections posted as reversing journals.
   - `ChartOfAccountsSeeder` seeds the standard trading-company chart (cash, per-bank-account children, AR, full goods inventory, empties inventory at deposit value, GRNI, input/output VAT, withholding payable, AP bottler, customer deposits for empties, prepaid customers, sales, COGS, excise in cost, expenses, payroll, fixed assets & depreciation, equity), branch cost centres, and FY 2026 open monthly periods.


### 2026-12-15 — Module 13, Task 2: Automatic Posting & Weighted-Average Inventory Costing

1. **Idempotent Event Posting (`AutoPostingServiceContract`) & `InventoryCostService`**
   - Created `account_mappings` (editable in Filament at `/admin/finance-account-mappings`) and `inventory_costs` (row-locked weighted-average unit cost per product per branch including excise & service charge, excluding recoverable VAT; empties valued separately at current deposit).
   - `AutoPostingService` guarantees one journal per `(branch_id, source_type, source_id)` so event re-delivery is harmless across GRN, supplier invoice/payment, sales invoice/release (COGS), van settlement (routing cash shortage to `1030`), stock adjustments, empties, expenses, and payroll.


### 2026-12-15 — Module 13, Task 3: Ledgers, Banking, Expenses, Fixed Assets & SoD

1. **Cashbook, Bank Reconciliation, Operating Expenses & Fixed Assets**
   - Added `bank_statement_lines`, `operating_expenses`, and `fixed_assets` with `LedgerAndBankingServiceContract`.
   - `confirmCustomerBankPayment()` and `approveAndPostExpense()` enforce SoD Rule 4 (creator/receiver cannot confirm or approve).
   - `verifyFourWayMatchForSupplierPayment()` checks signed PO, posted GRN, delivery note reference, supplier invoice, and SoD before payment approval.
   - `postMonthlyDepreciation()` posts straight-line depreciation (`Dr 6050 / Cr 1590`) for active branch fixed assets.


### 2026-12-15 — Module 13, Task 4: Financial Statements, Tax Reports & Month-End Close

1. **Per-Branch & Consolidated Financial Statements (`FinancialReportingServiceContract`)**
   - Implemented `trialBalance()`, `incomeStatement()`, `balanceSheet()`, `cashFlowSummary()`, and `taxReports()` (VAT output/input, withholding payable, excise cost — reports only, no filing) supporting both single-branch (`$branchId !== null`) and consolidated (`$branchId === null`) views.
   - Added `month_end_closes` and `completeMonthEndClose()` requiring all 4 reconciliations (`supplier_accounts_reconciled`, `stock_value_reconciled`, `empties_value_reconciled`, `bank_balances_reconciled`) before signing off and locking the `FiscalPeriod`.
   - Added `FinancialStatementsPage` (`/admin/finance-reports`) in Filament.


### 2026-12-15 — Module 13, Task 5: Acceptance Verification & Wrap-Up

1. **Module 13 Acceptance Suite (`FinanceAcceptanceTest`)**
   - Verified idempotent balanced posting for all business events, exact bottler invoice (`G 1,480,500.10 = GRNI 1,287,391.39 + Input VAT 193,108.71`) and payment (`AP 1,480,500.10 = Bank 1,448,720.71 + WHT 31,779.39`), sales invoice (`net_due 10,650.00` with deposit + empties credit), weighted-average COGS matching `Inventory (1200)` GL balance, consolidated reports equaling sum of branches, bank payment confirmation & reconciliation unmatched listing, and locked fiscal period blocking new postings.


### 2026-12-15 — Module 14, Task 1: Employee Master, Termination Deactivation & Sensitive Field Isolation

1. **Employees (`employees`) & Sensitive Field Gating**
   - `Employee` cannot be deleted (`ImmutableDocumentException`); `EmployeeService::terminate()` sets `status = 'terminated'` and deactivates the linked `users.is_active = false`.
   - Sensitive fields (`id_number`, `bank_account_ref`, `pension_no`, `base_salary`) are restricted strictly to `HR Officer` and `Owner/General Manager` via `EmployeeService::canViewSensitive()` / `serializeForViewer()`.
   - Registered `EmployeesImportDefinition` (`hr.employees`) with `ImportRegistryContract` in `HrServiceProvider::boot()`.


### 2026-12-15 — Module 14, Task 2: Attendance, Leave & Shifts

1. **Daily Attendance, CSV Import, Leave Approval SoD & Shifts**
   - Created `attendance_records`, `leave_types`, `leave_balances`, `leave_requests`, `shifts`, and `shift_assignments`.
   - `AttendanceLeaveService::approveLeave()` enforces SoD (requester/employee cannot approve their own leave), deducts `leave_balances.used_days`, and writes `status = 'leave'` rows into `attendance_records`.


### 2026-12-15 — Module 14, Task 3: Configurable Payroll Engine & Module 11 Shortage Integration

1. **Zero Hard-Coded Tax Rates & Pure `PayrollCalculator`**
   - Created effective-dated `pay_components`, `income_tax_bands`, `pension_rates`, `overtime_rules`, `salary_structures`, `loans_advances`, `hr_shortage_recoveries`, `payroll_runs`, and `payslips` (`Printable`).
   - `PayrollCalculator` uses `BigDecimal` + `Rounding::money()` exclusively with progressive bands supplied from DB tables.
   - `RecordHrShortageOnVanShortage` subscribes to Module 11's `ShortageRecoveryRequested` and creates `pending` `hr_shortage_recoveries`; only `approved` recoveries are deducted in `PayrollRunService::calculateRun()`. Posting enforces SoD (`proposed_by !== approved_by`) and emits `PayrollPosted`.


### 2026-12-15 — Module 14, Task 4: Safety, Licences, Training & Salesman Incentives

1. **`OperatorLicenceCheck`, Fire Drills & Module 11 Incentive Calculation**
   - Created `licences`, `ppe_issues`, `training_records`, `fire_drills`, and `sales_targets`.
   - Implemented `Hr\Contracts\OperatorLicenceCheck` (`RealOperatorLicenceCheck`) for forklift (Module 06) and driver (Module 15) licence expiry verification, twice-a-year fire drill compliance checks, and `SafetyAndTargetsService::calculateSalesmanIncentive()` computing incentives from Module 11 signed/settled trips.


### 2026-12-15 — Module 14, Task 5: HR Dashboard & Employee Self-View Payslips

1. **Back-Office HR Dashboard & Read-Only Field Payslip Self-View**
   - Added `HrDashboardPage` (`/admin/hr-dashboard`) displaying branch headcount, 30-day expiring licences, pending leave requests, and recent payroll runs.
   - Added `GET /api/field/v1/hr/my-payslips` (`FieldPayslipController`) and `MyPayslipsView.vue` (`/field/my-payslips`) returning strictly the authenticated user's own posted payslips.


### 2026-12-15 — Module 14, Task 6: Acceptance Verification & Wrap-Up

1. **Module 14 Acceptance Suite (`HrAcceptanceTest`)**
   - Verified `PayrollCalculator` with test-only bands (`6,000` gross -> `450` tax, `420` employee pension, `660` employer pension, `5,130` net), Module 11 `ShortageRecoveryRequested` pending -> approved -> deducted gating, loan balance reduction on post, SoD on payroll approval, posted `PayrollRun` immutability (`ImmutableDocumentException`) + single `PayrollPosted` emission, expired forklift licence failing `OperatorLicenceCheck`, user deactivation on termination, branch isolation, and salary hiding from non-HR roles.


### 2026-12-15 — Module 15, Task 1: Vehicles, Driver Eligibility & Expiry Alerts

1. **Vehicle Register, Plate Backfill & HR Licence Integration**
   - Created `vehicles` and additive `vehicle_id` foreign keys on `dispatch_sheets` and `trips` (preserving existing `vehicle` plate columns for backward-compatible lookups).
   - `FleetVehicleService::checkDispatchEligibility()` verifies driver driving licences via Module 14's `OperatorLicenceCheck` and enforces insurance/roadworthiness expiry (`fleet_expiry_enforcement`: `block` default | `warn`).
   - `expiringDocumentAlerts()` raises alerts at 30, 14, and 7 days before insurance or roadworthiness expiry.


### 2026-12-15 — Module 15, Task 2: Fuel Logs & Odometer Anomaly Tracking

1. **Fuel Economy Rolling Average & Trip Distance**
   - Created `fuel_logs` and additive `odometer_out`, `odometer_in`, `distance_km` on `trips`.
   - `FuelAndOdometerService::recordFuelLog()` computes `total = litres × unit_price` with `BigDecimal`, flags decreasing odometer readings (`odometer_flag`), and flags fuel economy deviating >30% from the vehicle's last-5-fill rolling average (`abnormal_economy_flag`).


### 2026-12-15 — Module 15, Task 3: Maintenance Plans, Work Orders & `WorkOrderCompleted`

1. **Preventive/Corrective Maintenance & Dispatch Blocking**
   - Created `maintenance_plans`, `work_orders`, `WorkOrderCompleted` (`ShouldDispatchAfterCommit`), and `MaintenanceService`.
   - Starting a work order sets `vehicles.status = 'maintenance'` (blocking dispatch); completing it restores `active`, advances linked plan `next_due_km`/`next_due_on`, and emits `WorkOrderCompleted` for Finance.


### 2026-12-15 — Module 15, Task 4: Pre-Trip Inspection Gate & Fleet Incidents

1. **Enriched `VehicleInspectionGate` & Fleet `incidents`**
   - Bound `Fleet\Services\FleetVehicleInspectionGate` to `Warehouse\Contracts\VehicleInspectionGate`: any failed critical item blocks gate-out and automatically opens a corrective `WorkOrder` for the linked vehicle.
   - Created `incidents` (linking to `vehicle_id`, `trip_id`, and Module 11 `trip_incident_id`) requiring `police_report_ref` for `accident` and `theft`.


### 2026-12-15 — Module 15, Task 5: Fleet Cost Reporting Read Model

1. **Per-Vehicle & Channel Economics (`FleetCostReportContract`)**
   - Implemented `FleetCostReportService::monthlySummary()` aggregating fuel, completed maintenance work orders, and assigned driver salary per vehicle (`litres_per_100km`, `cost_per_trip`, `cost_per_case`), comparing depot (`0.00` vehicle cost) vs van and delivery channels for Module 16.


### 2026-12-15 — Module 15, Task 6: Fleet Screens & Field PWA Endpoints

1. **Back-Office Filament Pages & Field PWA API (`app/Modules/Fleet`)**
   - Added `FleetOperationsPage` (`/admin/fleet-operations`) covering the vehicle register, 30/14/7-day document expiry board, fuel logs, work orders, and incidents, and `FleetCostDashboardPage` (`/admin/fleet-cost-dashboard`) surfacing monthly per-vehicle costs and depot vs van vs delivery channel economics from `FleetCostReportContract`.
   - Added Sanctum-authenticated Field PWA endpoints in `FieldFleetController` (`/api/field/v1/fleet/pre-trip-inspection` with inspection photo paths and `/api/field/v1/fleet/fuel-logs` with receipt photo capture), routed via `app/Modules/Fleet/Routes/api.php`.


### 2026-12-15 — Module 15, Task 7: Fleet Acceptance & Wrap-Up

1. **Module 15 Acceptance Verification (`app/Modules/Fleet/Tests/FleetAcceptanceTest.php`)**
   - Verified all 5 acceptance criteria end-to-end: 30/14/7-day insurance expiry alerts + dispatch block on expired insurance, failed pre-trip critical item blocking gate-out and auto-opening a corrective work order (with passing allowing release), odometer out/in distance + fuel economy outlier flagging, km-interval maintenance plan due alerts + maintenance status blocking assignment, and exact cost per case (`1,000.00` fuel + `500.00` maintenance over `300` cases = `5.00` per case, `depot` = `0.00`).


### 2026-12-15 — Module 16, Task 1: Reporting Framework

1. **Report Registry, Runner, Exports & Queued Heavy Reports (`app/Modules/Reporting`)**
   - Implemented `ReportDefinition`, `ReportRegistryContract` / `ReportRegistry`, `ReportRunnerContract` / `ReportRunner`, `ReportArrayExport` (Maatwebsite Excel), `GenerateHeavyReportJob` (notifying the user via `NotificationServiceContract` when ready), `ReportViewerPage` (`/admin/reports`), and `resources/views/reports/pdf-layout.blade.php` (DomPDF landscape A4 layout).
   - Enforced `reporting.reports.view_cost` by stripping cost/margin columns from metadata, rows, and summaries for users without that permission, and restricted `consolidated` cross-branch mode to users with a global (`branch_id IS NULL`) role assignment.


### 2026-12-15 — Module 16, Task 2: Owner Dashboard

1. **Executive Owner Dashboard (`OwnerDashboardContract`, `OwnerDashboardService`, `OwnerDashboardPage`)**
   - Aggregates all 8 owner widgets via read-optimised `DB::table(...)` queries: sales by branch and channel (current vs previous period), cash/bank position from posted GL accounts `1010`/`1020`, available stock value from `stock_balances` × `inventory_costs.weighted_avg_unit_cost`, open and overdue receivables, customer & bottler empties exposure (cases + ETB), open supplier claims, pending approvals & deviation logs, and KPI scorecards from the existing `kpi_snapshots` table with targets (`count_accuracy` 99%, `breakage_rate` 0.5%, `fefo_compliance` 100%, `grn_timeliness` 95%, `empties_variance` 1%).


### 2026-12-15 — Module 16, Task 3: Full Report Catalogue (57 Reports)

1. **All 7 Report Categories Registered (`app/Modules/Reporting/Reports/`)**
   - Implemented `QueryReportDefinition` and registered all 57 reports across `OperationsReportCatalogue` (13), `SalesReportCatalogue` (11), `CreditReportCatalogue` (6), `EmptiesReportCatalogue` (5), `FinanceReportCatalogue` (12), `HrAndFleetReportCatalogue` (5, consuming `FleetCostReportContract` and `MaintenanceServiceContract`), and `ControlReportCatalogue` (5) during `ReportingServiceProvider::boot()`.
   - Verified all 57 reports execute cleanly against the migrated schema in `ReportCatalogueTest`.


### 2026-12-15 — Module 16, Task 4: Scheduled Report Delivery

1. **Email Subscriptions & Scheduler Command (`report_subscriptions`, `ReportSubscriptionService`, `reports:deliver-scheduled`)**
   - Added `report_subscriptions` table and `ReportSubscription` (`Auditable`) supporting `daily`, `weekly`, and `monthly` schedules in `pdf` or `xlsx` format via `ScheduledReportMail`.
   - Added `ReportSubscriptionService::seedDefaults()` pre-configuring the weekly near-expiry list (`ops.near_expiry`, `xlsx`) to Sales and the monthly KPI pack (`ops.count_accuracy`, `pdf`, consolidated) to the Owner, plus `php artisan reports:deliver-scheduled` for cron execution.


### 2026-12-15 — Module 16, Task 5: Reporting Acceptance & Wrap-Up

1. **Module 16 Acceptance Verification (`app/Modules/Reporting/Tests/ReportingAcceptanceTest.php`)**
   - Verified deterministic multi-branch dataset tying across 10+ reports (sales by branch/channel/SKU/customer, credit aging, empties customer & bottler balances, VAT, trial balance = stock valuation `15,000.00`, KPI count accuracy `99.50%`, and consolidated = sum of branches).
   - Verified `view_cost` column stripping, Excel export row parity with on-screen results, queued heavy-report execution (`GenerateHeavyReportJob`), and 50,000-invoice-line monthly sales performance completing well under 10 seconds.


### 2026-12-15 — Module 17, Task 1: Printable Documents Rendering Framework

1. **DomPDF Rendering Engine, `print_logs`, Frozen Payloads & Reusable Components (`app/Modules/Documents`)**
   - Added `print_logs` table (`document_type`, `document_id`, `user_id`, `printed_at`, `copy_number`, `frozen_payload`), `PrintLog`, `QrCodeGenerator` (offline-safe SVG data URI), and `DocumentPrinterContract` / `DocumentPrinterService`.
   - First print freezes `toPrintData()` into `print_logs.frozen_payload` so posted-document reprints (`copy_number >= 2`) render identical data with a visible `COPY` watermark.
   - Added shared A4 Blade layout (`documents::layouts.document`) with company/branch header, QR deep-link, `Page x of y` footer, and 6 reusable components (`signature-block`, `checklist-table`, `line-table`, `empties-table`, `variance-table`, `photo-thumbnails`).


### 2026-12-15 — Module 17, Task 2: All 26 Procedures Document Templates

1. **Complete Form Template Library (`DocumentTemplateCatalog`, `DocumentViewModel`, `templates/*.blade.php`)**
   - Implemented all 26 dedicated Blade templates across all 12 document groups (PO, GRN, gate log/pass, supplier claim/credit note register, empties receipt, blind stock count sheet, count variance, adjustment request, destruction certificate with 2 witnesses, quarantine decision, pick list, dispatch sheet with seal & joint-count, delivery note, customer invoice/statement/return slip, stock transfer, van settlement with 4 sign-offs, depot day closing, payment voucher, cheque register, payslip, payroll register, and vehicle inspection).
   - Verified all 26 templates render valid A4 PDFs with required fields and signature blocks in `DocumentTemplatesTest`.


### 2026-12-16 — Module 17, Task 3: PDF Quality, Multi-Page Pagination & Snapshot Verification

1. **Multi-Page Pagination & Snapshot Quality (`layouts/document.blade.php`, `DocumentQualitySnapshotTest.php`)**
   - Added `thead { display: table-header-group; }`, `tfoot { display: table-row-group; }`, `tr { page-break-inside: avoid; }`, and `.sig-grid { page-break-inside: avoid; }` to `documents::layouts.document` so large tables repeat headers on every page and render totals cleanly on the last page.
   - Verified 80-line multi-page PDF pagination, exact source-number parity, and signature block presence in `DocumentQualitySnapshotTest`.


### 2026-12-16 — Module 17, Task 4: Printable Documents Acceptance & Wrap-Up

1. **QR Deep-Link Route & Acceptance Verification (`DocumentResolveController`, `DocumentsAcceptanceTest.php`)**
   - Added permission-checked QR deep-link route `GET /admin/documents/{type}/{id}` (`documents.resolve`) returning `401` for guests, `403` for unprivileged users, and `200` with `print_count` for authorized users.
   - Verified all 12 document groups (5+ required fields including document number and branch), frozen-payload reprint parity with `COPY` watermark, blind count sheet omission of system quantities, and print log incrementing in `DocumentsAcceptanceTest`.


### 2026-12-20 — Module 18, Task 1: Master Data & Opening Balance Importers

1. **Immutable `OpeningBalance` Document & Complete Go-Live Importer Suite (`app/Modules/Migration`)**
   - Added `opening_balances` table, `OpeningBalance` model (`BelongsToBranch`, `Auditable`, immutable once posted), and `opening_balance` (`OPB`) sequence in `DocumentSequenceSeeder`.
   - Added missing master-data importers `fleet.vehicles` (`VehiclesImportDefinition`) and `finance.accounts` (`ChartOfAccountsImportDefinition`), plus 9 idempotent opening-balance importers (`opening.customer_invoices`, `opening.customer_prepaid`, `opening.empties_balances`, `opening.supplier_balances`, `opening.supplier_claims`, `opening.bank_cash_balances`, `opening.employee_loans`, `opening.fixed_assets`, `opening.trial_balance`) alongside `warehouse.opening_stock`.
   - Every importer supports template download, validation, dry run, chunked commit, idempotent re-run, and a reconciliation summary (`rows_in_file`, `rows_imported`, `file_total`, `system_total`).


### 2026-12-20 — Module 18, Task 2: Data Quality & Opening-Balance Cross-Check Gates

1. **`DataQualityGateContract` / `DataQualityGateService` & `migration:quality-gates` Command**
   - Implemented 7 pre-go-live master-data quality checks (blank status/weight, shelf vs bottler base price mismatch, returnable products missing `returnable_links`, duplicate customer ID/phone, negative/missing customer credit limits, batches without expiry, locations over capacity).
   - Implemented 5 opening-balance subledger-to-GL cross-checks (`stock_vs_gl_inventory` `1200`, `empties_vs_gl_empties` `1250`, `customer_debts_vs_gl_receivables` `1100`, `supplier_balances_vs_gl_payables` `2010`, and `trial_balance_balanced`) using exact `BigDecimal` arithmetic.


### 2026-12-20 — Module 18, Task 3: Cut-Over Tooling, Parallel Run & Rollback

1. **Cut-Over Freeze/Open, 4-Way SoD Sign-Off, Parallel Run & Rollback (`app/Modules/Migration`)**
   - Added `cutover_signoffs`, `parallel_run_reconciliations`, and `downtime_entries` tables plus `CutoverServiceContract` / `CutoverService`.
   - Added Artisan commands `erp:cutover:check {branch}`, `erp:cutover:freeze {branch}`, and `erp:cutover:open {branch}` enforcing 4 distinct sign-off users (GM, Finance, Warehouse lead, Sales lead) before unfreezing.
   - Added `scripts/cutover-rollback.sh` for pre-opening-balance `mysqldump` snapshots and scripted restores.


### 2026-12-20 — Module 18, Task 4: Training Demo Branch & Go-Live Documentation

1. **Training Seeder, Role Guides & Go-Live Runbook**
   - Added `TrainingDemoBranchSeeder` seeding an isolated `TRN` training branch with sample role users, customers, and vehicles.
   - Added `docs/GO_LIVE.md` (pilot-branch-first runbook, freeze/snapshot/import/check/sign-off/open/rollback steps, and pilot checklist) and 8 role-based guides in `docs/guides/*.md`.


### 2026-12-20 — Module 18, Task 5: Data Migration & Go-Live Acceptance & Wrap-Up

1. **Module 18 Acceptance Verification (`app/Modules/Migration/Tests/MigrationAcceptanceTest.php`)**
   - Verified all 5 acceptance scenarios end-to-end: stock import missing expiry rejected with row error & clean file matching `stock_ledger` totals (`qty_delta_units`), opening trial balance requiring debits = credits (rejecting even `0.01` imbalance), `erp:cutover:check` failing on `0.01` stock-vs-GL variance and passing when fixed, idempotent re-runs & immutable `OpeningBalance` enforcement, and late downtime entry preserving manual document number, date, and `within_24h = false`.


### 2026-12-20 — Module 19, Task 1: Security Hardening

1. **Security Headers, Rate Limiting, Upload Scanner & Dynamic Route Sweep**
   - Added global `SecurityHeaders` middleware (`X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, Filament/PWA-compatible `Content-Security-Policy`, and `Strict-Transport-Security` on HTTPS/production).
   - Configured named `login` (5/min) and `api` (60/min) rate limiters in `AppServiceProvider`.
   - Added `FileScannerContract`, `DefaultFileScanner` (rejecting PHP tags and ELF/MZ/shebang executables), and `UploadValidator` (extension, MIME, 10 MB size cap, scan hook).
   - Added `tests/Feature/SecurityHardeningTest.php` dynamically sweeping all `auth:sanctum` API routes, verifying security headers, upload scanning, and `audit_logs` append-only immutability.


### 2026-12-20 — Module 19, Task 2: Performance & Reliability

1. **k6 Peak Depot Script, Supervisor Workers, Failed-Job Alerting & Idempotent Replay Verification**
   - Added `scripts/k6/peak-depot.js` (50 concurrent VUs, `p(95)<2000ms` threshold) and `deploy/supervisor/hboccd-worker.conf` (4 supervised queue workers).
   - Added `Queue::failing(...)` critical alerting hook in `AppServiceProvider`, scheduled `reports:deliver-scheduled` (hourly) and `ledger:verify` (daily 02:00) in `routes/console.php`, and verified shuffled duplicate PWA batch replay in `tests/Feature/PerformanceAndReliabilityTest.php`.


### 2026-12-20 — Module 19, Task 3: Backup, Recovery & Monitoring

1. **Encrypted Backups, Quarterly Restore Drill & `/api/health` Endpoint**
   - Added `scripts/backup-nightly.sh` (AES-256-CBC encrypted MySQL dump + `rclone` off-server sync of DB and private files, 30 daily / 12 monthly retention) and `scripts/restore-drill.sh` (decrypt/restore + `ledger:verify` + Trial Balance verification).
   - Added `GET /api/health` (`HealthCheckController`) reporting DB status, free disk MB, and `failed_jobs_count`, and documented the 4-hour RTO, scheduler inventory, and uptime/alerting setup in `docs/OPERATIONS.md`.


### 2026-12-20 — Module 19, Task 4: Automated SRS Section 10 Acceptance Suite

1. **`tests/Acceptance/SrsAcceptanceSuiteTest.php` (13 Exact-Number Acceptance Tests)**
   - Added `Acceptance` test suite to `phpunit.xml` and `tests/Pest.php`.
   - Implemented all 13 SRS section 10 rows with exact numbers (Purchase invoice `A 912,313.11` -> `payable 1,448,720.71`; Coke 300ml `705.00` incl. VAT; GRN 1,650/1,644/6 & 450/446/4; blind count sheet; FEFO ordering; empties +300 cases; sales `10,650.00` & 4 cases owed; credit block; van variance `-100.00`; 4-way SoD rejection; 26 printable templates; pilot import zero-variance reconciliation; backup/restore & `/api/health`).


### 2026-12-20 — Module 19, Task 5: UAT Scripts & Release Packaging

1. **Role-Based UAT Scripts, Defects Log, Changelog & Release Checklist**
   - Added scripted UAT test cases with sign-off tables for all 7 roles (`docs/uat/{storekeeper,cashier,salesman,supervisor,finance,hr,owner}.md`) and `docs/uat/defects-log.md`.
   - Added `CHANGELOG.md` (`v1.0.0`) and `docs/RELEASE_CHECKLIST.md` (pre-release checks, production env review, DB dry-run & seed, rollback instructions, and post-release smoke tests).


### 2026-12-20 — Module 19, Task 6: Final Acceptance & Release Wrap-Up (`v1.0.0`)

1. **Release Readiness & Complete Verification (`ReleaseReadinessTest.php`)**
   - Verified all UAT scripts, release checklist, changelog, k6 script, Supervisor config, and `bash -n` syntax on `backup-nightly.sh`, `restore-drill.sh`, and `cutover-rollback.sh`.
   - All 19 modules (00 through 19) complete with full Pint, Larastan (0 errors), and Pest + SRS Section 10 acceptance suite green.
