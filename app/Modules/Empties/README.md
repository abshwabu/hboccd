# Empties Module (Module 08 — Empties and Returnables)

## Responsibility

Owns the returnable packaging engine: separate inventories of bottles, crates, and pallets (`empties_stock`), append-only `empties_ledger`, customer and bottler empties balances (in components, cases, and ETB at current deposits), receipts, weekly reconciliation, and cash settlement (`EMP-01` to `EMP-09`).

## Tables

| Table | Purpose |
| --- | --- |
| `empties_ledger` | Append-only (Eloquent + MySQL/SQLite `BEFORE UPDATE`/`BEFORE DELETE` triggers) component ledger (`party_type`: `customer|bottler|van|warehouse`, `returnable_item_id`, `condition`: `good|damaged|foreign|broken`, `qty_delta`, `value_delta` at deposit in force) |
| `empties_stock` | Branch-scoped (`BelongsToBranch`) derived depot empties inventory per `returnable_item_id`, `condition`, and optional `location_id` (bottles, crates, and pallets tracked as separate accounts) |
| `empties_receipts` / `empties_receipt_lines` | Branch-scoped (`BelongsToBranch`, `Auditable`, `PostableDocument`, `Printable`) empties receipts (`van_settlement`, `customer_depot`, `from_bottler`, `to_bottler`) tracking source vs warehouse recount differences, sort splits (`good|damaged|foreign|broken`), deposit snapshots, and `balance_before`/`balance_after` |
| `empties_reconciliation_runs` | Weekly empties reconciliation snapshots per branch (`opening_balance`, `bought_qty`, `delivered_to_customers_qty`, `collected_from_customers_and_vans_qty`, `returned_to_bottler_qty`, `expected_closing_balance`, `closing_balance`, `variance_pct`, `investigation_id`) |

## Services & Contracts

- `EmptiesLedgerServiceContract` / `EmptiesLedgerService`:
  - `recordComponentMovement()` — appends a loose bottle/crate/pallet movement to `empties_ledger` and atomically updates `empties_stock` (with row lock and negative-stock refusal) for `party_type = warehouse`.
  - `recordEmptyCaseSkuMovement()` — expands `N` empty cases via Module 02 `returnable_links` into separate bottle and crate rows; PET products (`is_returnable = false`, no links) never create returnable rows.
  - `partyBalance()` — computes customer or bottler balance in components, equivalent cases + loose (via `empty_case_product_id`), and ETB at the current effective deposit.
  - `depotStockSummary()` & `currentDeposit()`.
- `EmptiesReceiptServiceContract` / `EmptiesReceiptService`:
  - `createDraft()` (numbered via `DocumentNumber::next('empties_return', ...)`, snapshots `deposit_per_unit` and `balance_before`).
  - `recordWarehouseRecountAndSort()` (records `count_difference`, rejects `foreign`/`broken` at `0.00` credit, applies `damaged_empties_credit_mode` `none|partial|full`).
  - `post()` (blocks until sort is complete; requires joint signatures in `document_signoffs` for `to_bottler`; writes `empties_ledger` & `empties_stock`, snapshots `balance_after`).
- `EmptiesServiceContract` / `EmptiesService` (cross-module facade for Sales, Settlement, and Finance):
  - `issueWithSale()` — increases account customer's empties balance by returnable cases sent out and returns exact deposit ETB; walk-ins create no balance; PET produces `0.00`.
  - `creditReturn()` — returns credit ETB for good empties, increases depot `empties_stock`, and reduces account customer balance.
  - `balance()` — returns customer balance in components, cases, and ETB at current deposit.
  - `settleInCash()` — settles customer empties balance in cash (`charge_customer` | `payout_customer`) at current deposit with `empties.empties_returns.approve` manager approval and audit log entry.
- `BottlerEmptiesRecorder` contract (owned by Module 08, called by Module 06) bound to `RealBottlerEmptiesRecorder`: records returnables received with bottler deliveries (`+`) and empties sent back (`-`) so `bottler balance = owed before + received - sent back`.
- `EmptiesReconciliationServiceContract` / `EmptiesReconciliationService` & scheduled `RunWeeklyEmptiesReconciliationJob` (Mondays 06:30): computes weekly opening, bought (posted GRN full-goods cases × returnables per case), delivered, collected, returned to bottler, closing, and variance %. Opens a Module 07 `Investigation` (via `InvestigationServiceContract`) for the `Operations Manager` when `variance_pct > empties_variance_pct` (default `1%`).
- Monthly full count integration: `EmptiesServiceContract::depotCountLines()` exposes depot empties lines (bottles, crates, pallets) to Module 07 `CountPlanner::planMonthlyFullCount()` and `BlindCountService`, and count variance adjustments post through `EmptiesServiceContract::adjustFromCount()`.

## Filament & Field PWA Screens

- `EmptiesBalancesPage` (`/admin/empties-balances`, `Empties` group) — Depot empties stock (bottles/crates/pallets), customer balances, bottler balances, and **Settle Balance in Cash** manager action.
- `EmptiesReceiptResource` (`/admin/empties-receipts`, `Empties` group) — Empties receipts list with `balance_before`, `balance_after`, and `Post Receipt` action.
- `EmptiesReconciliationRunResource` (`/admin/empties-reconciliation-runs`, `Empties` group) — Weekly reconciliation history and on-demand **Run Reconciliation** action.
- Field PWA: `EmptiesSortView.vue` (`/field/empties`) — Empties Clerk recounting & sorting screen backed by idempotent `/api/field/v1/empties-receipts*` endpoints.

## Permissions

- `empties.empties_ledger.{view,create,edit,approve,post,reverse,export}`
- `empties.empties_returns.{view,create,edit,approve,post,reverse,export}`

## Settings Keys

- `damaged_empties_credit_mode` (`none | partial | full`, default `none`, branch-scoped) — controls credit rate for damaged empties on receipts.
- `empties_variance_pct` (decimal %, default `1`, branch-scoped) — weekly reconciliation threshold above which a Module 07 Investigation is opened for the Operations Manager.
- `tolerance_empties` (decimal, branch-scoped) — empties count variance tolerance.

## Events

- Module 08 currently exposes synchronous contracts (`EmptiesServiceContract`, `EmptiesLedgerServiceContract`, `EmptiesReceiptServiceContract`, `EmptiesReconciliationServiceContract`, `BottlerEmptiesRecorder`) and calls Module 07's `InvestigationServiceContract` for variance escalations. Outbound financial/GL posting events will be subscribed by Module 13 (Finance) as needed.

## Cross-Module Communication

Other modules interact with `Empties` only through `Contracts/`, `DTOs/`, and `Events/`.
