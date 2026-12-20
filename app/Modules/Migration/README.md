# Migration Module (Import Framework)

## Responsibility

Owns the reusable Excel (`.xlsx`) and CSV import framework used across the ERP for initial data loading and master updates (`import_runs`, `import_errors`, `ImportDefinition`, `ImportRegistry`, `ImportRunnerService`, chunked transactional queue jobs, and the Filament `Imports` page).

## Tables

| Table | Purpose |
| --- | --- |
| `import_runs` | Audit trail of every `dry_run` and `commit` run (`type`, `file_path`, `mode`, `status`, row counts, `started_by`, `finished_at`, `summary` JSON) |
| `import_errors` | Per-row validation errors and data-quality warnings (`run_id`, `row_number`, `column`, `severity`, `message`, `raw` JSON) |
| `opening_balances` | Immutable `OpeningBalance` documents dated the cut-over date (`document_no`, `category`, `cutover_date`, `natural_key`, `amount_etb`, `qty`, `status`, `payload`) |

## Contracts, DTOs & Services

- `App\Modules\Migration\Contracts\ImportDefinition` — abstract base class (`type`, `label`, `headers`, `sampleRow`, `rules`, `naturalKey`, `rowToModel`, `dataQualityChecks`, `reconcile`).
- `App\Modules\Migration\Contracts\ImportRegistryContract` / `ImportRegistry` — modules register their own `ImportDefinition` instances during `boot()`.
- `App\Modules\Migration\Contracts\ImportRunnerContract` / `ImportRunnerService` — `dryRun()`, `commit()`, `exportTemplateCsv()`, `exportTemplateXlsx()`, `exportErrorsCsv()`.
- `App\Modules\Migration\Contracts\DataQualityGateContract` / `DataQualityGateService` + `RunDataQualityGatesCommand` (`php artisan migration:quality-gates {branch_code}`) — master-data quality checks (blank status/weight, shelf vs base price mismatch, missing empty-case returnable link, duplicate customer ID/phone, negative/missing credit limits, batches without expiry, locations over capacity) and 5 opening-balance subledger-to-GL cross-checks (stock vs `1200`, empties vs `1250`, customer AR vs `1100`, supplier AP vs `2010`, trial balance debits = credits).
- `ProcessImportChunkJob` — executes each chunk inside a `DB::transaction()` so a failing chunk rolls back cleanly without corrupting other chunks.

## Registered Importers (Modules 03–18)

- **Catalog**: `catalog.products`, `catalog.price_components`, `catalog.price_lists`, `catalog.returnables`.
- **Parties**: `parties.customers` (with limits & tiers), `parties.suppliers`, `parties.banks_accounts`, `parties.routes`, `parties.reason_codes`.
- **Warehouse**: `warehouse.locations`, `warehouse.opening_stock` (via `StockService`).
- **HR, Fleet & Finance Master Data**: `hr.employees`, `fleet.vehicles`, `finance.accounts`.
- **Opening Balances (Immutable `OpeningBalance` documents dated cut-over date)**: `opening.customer_invoices`, `opening.customer_prepaid`, `opening.empties_balances`, `opening.supplier_balances`, `opening.supplier_claims`, `opening.bank_cash_balances`, `opening.employee_loans`, `opening.fixed_assets`, `opening.trial_balance` (enforces debits = credits).

## Filament Screen & Routes

- `ImportsPage` (`/admin/imports`, Administration group) — upload `.xlsx`/`.csv`, download templates, inspect run history and per-run errors/warnings.
- `GET /admin/imports/templates/{type}?format=csv|xlsx`
- `GET /admin/imports/runs/{run}/errors.csv`

## Permissions & Settings Keys

- Permissions: `migration.imports.{view,create,post}`
- Settings keys consumed by `catalog.products` importer: `price_difference_tolerance` (fallback `0.01`), `vat_rate` (fallback `15`).
- Events: `ImportRun` mutations are audited via `Auditable`.

## Cross-Module Communication

Other modules register importers through `App\Modules\Migration\Contracts\ImportRegistryContract` and extend `App\Modules\Migration\Contracts\ImportDefinition`.
