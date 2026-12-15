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
| `investigations` | Branch-scoped (`BelongsToBranch`, `Auditable`) variance investigations (`source` morph, `due_at = created + 24h`, `owner_id`, `status`, `findings`, `resolved_at`, `last_reminded_at`) |
| `adjustment_requests` / `adjustment_request_lines` | Branch-scoped (`BelongsToBranch`, `Auditable`, `PostableDocument`) stock adjustments valued at Module 02 landed cost with 3-user SoD and GM limit (`adjustment_gm_limit`) |
| `kpi_snapshots` | Branch-scoped monthly KPI snapshots (`count_accuracy_pct`, `breakage_rate_pct`) for Module 16 dashboards |
| `quarantine_cases` | Branch-scoped (`BelongsToBranch`, `Auditable`) quality holds (`restock`, `claim`, `destroy` decided by Quality & Safety Officer) |
| `destruction_certificates` | Branch-scoped (`BelongsToBranch`, `Auditable`, `PostableDocument`, `Printable`) write-offs requiring two distinct authorised witnesses |
| `housekeeping_logs` | Branch-scoped (`BelongsToBranch`, `Auditable`) daily supervisor-signed housekeeping logs backed by the `daily_housekeeping` checklist template |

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
- `BlindCountServiceContract` / `BlindCountService` + `NotifyDueInvestigationsJob` (scheduled hourly):
  - `blindSheetPayload()` and `/api/field/v1/count-sessions/{id}/blind-sheet` strictly omit `system_units` and `variance_units`.
  - `submitCount1()` enforces witness != counter and SoD Rules 5 (`PICK_COUNT`) & 6 (`COUNT_PERFORM`), idempotent by line `client_uuid`.
  - `enterSystemQuantities()` enforces SoD Rule 6 (`COUNT_VIEW_SYSTEM_QTY`, blocking counter), computes `variance_units = counted - system`, flags variances above `tolerance_count` for second-person recount, and opens a 24h `Investigation`.
  - `submitRecount()` enforces `recounter_id !== counter_id` and validates Module 03 `stock_count` reason codes (`A`–`G`).
- `AdjustmentServiceContract` / `AdjustmentService` + `StockAdjustmentPosted` event (`ShouldDispatchAfterCommit`) — values adjustments from Module 02 landed cost, requires GM approval above `adjustment_gm_limit`, enforces 3-user SoD (requester ≠ approver ≠ poster, and counter cannot post), and posts via `StockService`.
- `WarehouseAlertAndKpiServiceContract` / `WarehouseAlertAndKpiService` + `RunWarehouseAlertsAndKpisJob` — weekly near-expiry alerts (`near_expiry_days` default `30`/`15`) to Sales Manager, monthly low/overstock reviews, and monthly `kpi_snapshots` (`count_accuracy_pct`, `breakage_rate_pct`).
- `QuarantineAndRecallServiceContract` / `QuarantineAndRecallService` + `MoveExpiredStockToHoldJob` — Quality Officer quarantine decisions (`restock`, `claim`, `destroy`), two-witness `DestructionCertificate` (`written_off`), nightly `expired_hold` isolation, and batch recall tracing affected customers/routes/documents.
- `HousekeepingServiceContract` / `HousekeepingService` + `CheckMissingHousekeepingJob` — daily housekeeping checklist (`cleanliness`, `temperature_and_ventilation`, `leaks`, `pests`) signed by supervisor with missing-checklist alert.

## Commands, Importers & Seeders

- `php artisan ledger:verify {--branch=}` (`StockLedgerVerifier`) — recomputes balances from `stock_ledger` and reports any discrepancy against `stock_balances`.
- `LocationsImportDefinition` (`warehouse.locations`) — registered in `ImportRegistryContract` for branch-scoped Excel/CSV import of zones and locations.
- `OpeningStockImportDefinition` (`warehouse.opening_stock`) — registered in `ImportRegistryContract` and documented for Module 18 go-live cutover; writes idempotently through `StockServiceContract::receive()`.
- `WarehouseLayoutSeeder` — idempotently seeds all 8 zone types and 13 realistic locations per branch (`SHA` and `KOF`).

## Filament Screens

- `ZoneResource`, `LocationResource`, `BatchResource` (with Block/Unblock actions), `StockTransferResource` (with Dispatch/Receive actions), `CountSessionResource` (`/admin/count-sessions`, hiding `system_units` while `planned`/`counting`), `InvestigationResource` (`/admin/investigations`), `AdjustmentRequestResource` (`/admin/adjustment-requests`), `QuarantineCaseResource` (`/admin/quarantine-cases`), `DestructionCertificateResource` (`/admin/destruction-certificates`), `HousekeepingLogResource` (`/admin/housekeeping-logs`), `LiveStockPage` (`/admin/live-stock`), and `StockLedgerPage` (`/admin/stock-ledger`) under the `Warehouse` navigation group.
- Field PWA screens: `StockCountView.vue` (`/field/count` — blind counter & recount with `NumericKeypad`) and `QuarantineCaptureView.vue` (`/field/quarantine` — quarantine photo upload).

## Permissions & Settings Keys

- Permissions:
  - `warehouse.stock.{view,create,edit,approve,post,reverse,export,view_cost}` (`approve` governs FEFO overrides)
  - `warehouse.transfers.{view,create,edit,approve,post,reverse,export,view_cost}`
  - `warehouse.counts.{view,create,edit,approve,post,reverse,export,view_cost}`
- Settings keys consumed:
  - `interbranch_transfers_enabled` (default `false`) — gates inter-branch stock transfers.
  - `fefo_target_pct` (default `100`) — target benchmark for `FefoGuard::complianceSummary()`.
  - `near_expiry_days` (default `[30, 15]`) — thresholds used with `StockQueryService::stockNearExpiry($days)` and `WarehouseAlertAndKpiService`.
  - `tolerance_count` — count variance tolerance (cases) above which second-person recount + 24h investigation is forced.
  - `adjustment_gm_limit` — ETB threshold above which stock adjustment requests require Owner/General Manager approval.

## Cross-Module Communication

Other modules interact with `Warehouse` only through `Contracts/`, `DTOs/`, and `Events/`.


## Module 10 — Picking, Loading & Dispatch (WHS-13 to WHS-16)

- **Tables**: `pick_lists` (`pick_no`, `branch_id`, `source_type`: `sales_order|van_load|stock_transfer`, `source_id`, `truck_route_ref`, `status`: `created|picking|picked|verified|loaded|released|cancelled`, `picker_id`, `verifier_id`) and `pick_lines` (`product_id`, `batch_id`, `location_id`, `location_path`, `qty_units`, `picked_units`, `short_reason`: `S|D|L|O`, `drop_sequence`, `verified_units`).
- **Services & Contracts**:
  - `PickListServiceContract` / `PickListService`: FEFO allocation via `FefoAllocatorContract`, route sorting by `location_path`, multi-drop loading order (`loadOrderLines()` DESC `drop_sequence` — last drop loaded first), short-pick reason codes (`S|D|L|O`) calling `DepotSalesServiceContract::adjustForShortPick()` for depot orders, SoD Rule 5 second-person verification (`picker !== verifier`), verified-before-loaded gate, and reserved-to-issued consumption on release.
  - `RealPickListFactory` implements `Sales\Contracts\PickListFactory` (replacing `DefaultPickListFactory` while still honoring `demo_instant_dispatch`).
- **Dispatch Sheets & Load-Out (`dispatch_sheets`, `DispatchSheetServiceContract`, `VanLoadReleased`)**:
  - `dispatch_sheets` (`sheet_no`, `branch_id`, `pick_list_id`, `dispatch_type`: `van_load|delivery|depot_pickup|stock_transfer`, `vehicle_id` plate string, `driver_or_salesman`, `route`, `drops`, `seal_no`, `loaded_by`, `checker_id`, `opening_full_goods`, `empties_issued`, `space_kept_for_returns`, `checklist_run_id`, `status`: `draft|loading|signed_off|dispatched|cancelled`).
  - `completeJointLoadAndSignoff()` enforces the 5-item `dispatch_loadout` checklist (`last_drop_first`, `load_equals_pick_list`, `seal_applied`, `vehicle_clean_tarp_secure`, `gate_pass_issued`) and records joint signatures in `document_signoffs` (storekeeper + driver/salesman, or storekeeper + customer delivery-note signature on `depot_pickup`).
  - `dispatch()` releases the vehicle and dispatches `VanLoadReleased` (after commit) with `openingFullGoods` & `emptiesIssued` for Module 11 (Van sales) when `dispatch_type === 'van_load'`.
- **Gate-Out & Pre-Trip Vehicle Inspection (`VehicleInspectionGate`, `DispatchGateway`, `GateOutView.vue`)**:
  - Extended `gate_passes` with `dispatch_sheet_id`, `qr_token`, `driver`, `load_summary`, `released_at`, `odometer_out`, `odometer_in`, `security_user_id`, and `inspection_checklist_run_id`.
  - `VehicleInspectionGate` / `DefaultVehicleInspectionGate` enforces the 6-item `pre_trip_inspection` checklist (`tyres`, `lights`, `brakes`, `tarp`, `fuel`, `cleanliness`); any failure blocks gate-out (Module 15 enriches with fleet data).
  - `Sales\Contracts\DispatchGateway` bound to `RealDispatchGateway`: verifies pre-trip inspection, matches vehicle/driver/load (blocking release & raising a security alert on any mismatch), records departure time & odometer, consumes reserved stock via `StockService`, marks depot orders released, and dispatches `SaleReleased` (depot) or `VanLoadReleased` (van).
  - Field PWA: `GateOutView.vue` (`/field/gate-out`) backed by `GET /api/field/v1/gate-passes/{passOrQr}`, `POST /api/field/v1/gate-passes/{passOrQr}/inspection`, and idempotent `POST /api/field/v1/gate-passes/{passOrQr}/gate-out`.
- **Field PWA & Back-Office Dispatch Screens**:
  - Field PWA: `PickerView.vue` (`/field/pick` — location-sorted route, big tick/quantity controls, short-pick sheet, offline-tolerant), `CheckerView.vue` (`/field/verify` — SoD Rule 5 verification), `LoaderView.vue` (`/field/load` — last-drop-first sequence), and `GateOutView.vue` (`/field/gate-out` — security QR scan, pre-trip inspection, odometer out), backed by idempotent `/api/field/v1/pick-lists*` and `/api/field/v1/gate-passes*` endpoints.
  - Back-Office Filament: `PickListResource` (`/admin/pick-lists` — board by status), `DispatchSheetResource` (`/admin/dispatch-sheets` — list & infolist detail), and `GatePassHistoryPage` (`/admin/gate-pass-history` — outbound gate log history).
- **Module 10 Events, Permissions & Settings**:
  - Events: `VanLoadReleased` (dispatched after commit with opening full goods & empties for Module 11), `Sales\Events\SaleReleased` (dispatched on depot sale gate-out).
  - Permissions: `warehouse.stock.{view,edit,approve}`, `receiving.checklists.create`, `receiving.gate_logs.{view,create}`, `van.loads.{view,create}`, `sales.orders.view`.
  - Settings: `demo_instant_dispatch` (default `false`, honored by `RealPickListFactory`).
