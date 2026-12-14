# Warehouse Module (Module 04 — Warehouse Core)

## Responsibility

Owns the physical warehouse structure (zones, locations, batches) and (in subsequent tasks) the stock engine: stock balances, append-only stock ledger, FEFO allocation, transfers, and live stock views.

## Tables

| Table | Purpose |
| --- | --- |
| `zones` | Branch-scoped (`BelongsToBranch`) warehouse zones (`main`, `sub_main`, `receiving`, `loading_bay`, `quarantine`, `empties`, `expired_hold`, `returns`) |
| `locations` | Branch-scoped (`BelongsToBranch`) bin/rack locations (`code` e.g. `A-03-2`, `aisle`, `rack`, `level`, `capacity_units` in integer base units, `max_stack_height`, `pick_priority`, `status`, `shareable_rule` JSON) |
| `batches` | Product production/expiry lots (`unique(product_id, batch_code)`, `production_date`, `expiry_date`, `blocked_at`, `blocked_reason`) |
| `stock_balances` | Branch-scoped (`BelongsToBranch`) derived balances (`unique(branch_id, product_id, batch_id, location_id, status)`, integer `quantity_units`) |
| `stock_ledger` | Append-only stock ledger (Eloquent guards + MySQL/SQLite `BEFORE UPDATE`/`BEFORE DELETE` triggers) with `qty_delta_units`, document morph, `document_no`, `posted_at`, `reversal_of_id` |
| `fefo_overrides` | Branch-scoped (`BelongsToBranch`, `Auditable`) supervisor-approved FEFO override records counted toward the FEFO compliance KPI |
| `stock_transfers` | Branch-scoped transfer headers (`location`, `branch`, `van_topup`, `van_return`; statuses `draft`, `in_transit`, `received`, `cancelled`) numbered via `DocumentNumber::next('TRF', ...)` |
| `stock_transfer_lines` | Transfer line items (`product_id`, `batch_id`, `qty_units`, `dispatch_ledger_ids`, `receive_ledger_ids`) |
| `count_sessions` | Branch-scoped (`BelongsToBranch`, `Auditable`) stock count sessions (`spot`, `weekly_section`, `monthly_full`, `cycle`, `surprise`; statuses `planned` → `counting` → `system_entered` → `reviewing` → `closed`) numbered via `DocumentNumber::next('stock_count', ...)` |
| `count_lines` | Count sheet lines (`product_id`, `batch_id`, `location_id`, `count1_cases/loose`, `recount_cases/loose`, `counter_id`, `recounter_id`, `system_units` entered only after counting, `variance_units`, `reason_code` `A`–`G`, `client_uuid`) |

## Services, Contracts & Events

- `StockServiceContract` / `StockService` — single transactional entry point for all stock movements (`SELECT ... FOR UPDATE` row locks, negative-balance refusal, atomic `stock_balances` + `stock_ledger` writes):
  - `receive(productId, batchId, locationId, qty, status, document)`
  - `issue(productId, batchId, locationId, qty, document, fromStatus)` (from `available` or `reserved`; blocks expired/blocked batches)
  - `reserve(productId, qty, branchId, document, asOf)` (FEFO allocation skipping expired/blocked batches and non-sellable zones) and `release(reservation)`
  - `changeStatus(productId, batchId, locationId, fromStatus, toStatus, qty, document)`
  - `transfer(productId, batchId, fromLocationId, toLocationId, qty, document, status)`
  - `reverse(ledgerRowIds, reason, user)` (offsetting rows, prevents double reversal)
- `StockMoved` domain event (`ShouldDispatchAfterCommit`) dispatched on every committed movement.
- `FefoAllocatorContract` / `FefoAllocator::allocate($productId, $qtyUnits, $branchId, $options)` — orders available sellable stock by earliest expiry -> oldest receipt -> lowest `pick_priority`, skips expired/blocked batches, and honours reserved stock.
- `FefoGuardContract` / `FefoGuard::assertRelease(...)` — blocks releasing a newer batch while an older available batch exists unless a supervisor with `warehouse.stock.approve` records an audited override reason (never permits expired stock); `complianceSummary()` computes the FEFO compliance KPI %.
- `StockTransferServiceContract` / `StockTransferService` — manages `draft -> in_transit -> received | cancelled` transfers using `in_transit` status; inter-branch transfers require `interbranch_transfers_enabled = true` and a distinct receiving user at the destination branch.
- `StockQueryServiceContract` / `StockQueryService` — live stock views (`bySku`, `byBatch`, `byLocation`, `byStatus`, `minMaxStatus`) and Module 07 alert queries (`stockNearExpiry($days)`, `belowMin()`, `aboveMax()`), formatting all quantities via `App\Support\Qty`.
- `CountPlannerContract` / `CountPlanner` + `RunScheduledCountPlannerJob` (scheduled daily `06:00` for spot counts & Mondays `06:15` for weekly zone rotation in `routes/console.php`):
  - `planDailySpotCount()` selects at least 10 fast-moving SKUs (ranked by 30-day ledger issues) plus all high-value SKUs (by landed cost).
  - `planWeeklySectionCount()` rotates deterministically through active warehouse zones.
  - `planMonthlyFullCount()` covers finished goods + empties area and enforces a `Finance/Accountant` or `Quality and Safety Officer` witness.
  - `createManualCount()` supports manual `cycle`, `surprise`, and `monthly_full` count creation.

## Commands, Importers & Seeders

- `php artisan ledger:verify {--branch=}` (`StockLedgerVerifier`) — recomputes balances from `stock_ledger` and reports any discrepancy against `stock_balances`.
- `LocationsImportDefinition` (`warehouse.locations`) — registered in `ImportRegistryContract` for branch-scoped Excel/CSV import of zones and locations.
- `OpeningStockImportDefinition` (`warehouse.opening_stock`) — registered in `ImportRegistryContract` and documented for Module 18 go-live cutover; writes idempotently through `StockServiceContract::receive()`.
- `WarehouseLayoutSeeder` — idempotently seeds all 8 zone types and 13 realistic locations per branch (`SHA` and `KOF`).

## Filament Screens

- `ZoneResource`, `LocationResource`, `BatchResource` (with Block/Unblock actions), `StockTransferResource` (with Dispatch/Receive actions), `CountSessionResource` (`/admin/count-sessions`, hiding `system_units` while `planned`/`counting`), `LiveStockPage` (`/admin/live-stock`: By SKU, By Batch, By Location, By Status, Min/Max Levels), and `StockLedgerPage` (`/admin/stock-ledger`: filterable append-only ledger explorer) under the `Warehouse` navigation group. All screens format quantities with `App\Support\Qty` (`cases + loose`).

## Permissions & Settings Keys

- Permissions:
  - `warehouse.stock.{view,create,edit,approve,post,reverse,export,view_cost}` (`approve` governs FEFO overrides)
  - `warehouse.transfers.{view,create,edit,approve,post,reverse,export,view_cost}`
  - `warehouse.counts.{view,create,edit,approve,post,reverse,export,view_cost}`
- Settings keys consumed:
  - `interbranch_transfers_enabled` (default `false`) — gates inter-branch stock transfers.
  - `fefo_target_pct` (default `100`) — target benchmark for `FefoGuard::complianceSummary()`.
  - `near_expiry_days` (default `[30, 15]`) — thresholds used with `StockQueryService::stockNearExpiry($days)`.

## Cross-Module Communication

Other modules interact with `Warehouse` only through `Contracts/`, `DTOs/`, and `Events/`.
