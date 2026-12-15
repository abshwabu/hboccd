# Van Module (Module 11 — Van and Delivery Sales)

## Responsibility

Owns van sales and delivery trips under the owner's derived-quantity model (Decision D13): salesmen do not record individual sales; the system derives sold quantity from `opening + topups - midday_returns - breakage - return_count`, then settles cash, bank, empties, expenses, and credit sale declarations (`VAN-01` to `VAN-14`).

## Tables

| Table | Purpose |
| --- | --- |
| `trips` | Branch-scoped (`BelongsToBranch`, `Auditable`, `Printable`) van or delivery trips (`trip_type`: `van\|delivery`, `status`: `requested\|loaded\|released\|on_route\|returned\|counted\|settled\|signed`) |
| `trip_load_lines` | Per-product load ledger (`opening_units`, `topup_units`, `midday_return_units`, `breakage_units`, `counted_on_return_units`) with `derivedSoldUnits()` |
| `trip_empties_lines` | Per-returnable-item opening and return counts (`condition`: `good\|damaged\|foreign\|broken`) |
| `trip_breakages` | Branch-scoped in-transit breakage records (`product_id`, `qty`, `reason`, `photo`) |
| `trip_expenses` | Branch-scoped route expenses (`category`, `amount`, `receipt_photo`, `within_cap`, `approved_by`) |
| `trip_incidents` | Branch-scoped route incidents (`breakdown\|accident\|theft`, `police_report_ref`, `supervisor_count`, `insurance_claim_status`) |
| `trip_settlements` | Branch-scoped (`PostableDocument`, `Printable`) immutable settlement snapshots (`expected_values_snapshot`, `counted_cash`, `counted_bank`, `variances`, `signoffs`) |
| `credit_sale_declarations` | Branch-scoped van credit sale declarations (`customer_id`, `lines`, `goods_value`, `deposit_value`, `empties_credit_value`, `net_amount`, `empties_returned_by_customer`, `supporting_invoice_no`) |
| `delivery_orders` | Branch-scoped delivery trip orders linked to Module 09 invoices (`customer_id`, `lines`, `drop_sequence`, `status`) |
| `trip_transfers` | Dispatcher-issued `van_topup`, `midday_return`, and `backup_van_transfer` transfer documents |
| `trip_bank_deposits` | Same-day bank deposits (`bank_account_id`, `transaction_ref`, `amount`) when cash exceeds `van_cash_limit` |
| `trip_field_notes` | Field `price_dispute`, `lost_sale` (out-of-stock), and optional `outlet_visit` notes isolated from settlement math |
| `shortage_recoveries` | Branch-scoped salesman shortage recovery records (`amount`, `variance_type`, `policy`, `status`) dispatched to HR |

## Services, Contracts, Events & Listeners

- `LoadSuggesterContract` / `LoadSuggester` — proposes cases per SKU from average sold per route & weekday across past settled/signed trips.
- `VanTripServiceContract` / `VanTripService` — morning check-in, trip request (blocks if vehicle or salesman has an unsigned previous trip), dispatcher top-ups / mid-day returns / backup van transfer, breakage (reason + photo required), expenses (receipt photo + `van_daily_expense_cap` check), cash holding limit alert (`van_cash_limit`) + same-day bank deposits, incidents (accident/theft require `police_report_ref` + `supervisor_count`), and field notes.
- `VanSettlementServiceContract` / `VanSettlementService` — return counting, credit sale declarations (creates posted `van_credit` invoice via Module 09 contract and updates customer empties via Module 08 contract), exact Decision D13 expected cash & informational empties variance calculation, SoD Rule 8 sign-off chain (salesman + storekeeper + cashier + supervisor when variance > `tolerance_van_cash`), shortage recovery (`van_shortage_policy`), and surplus investigation (Module 07).
- `SyncOpeningLoadOnVanLoadReleased` — listens to Module 10's `Warehouse\Events\VanLoadReleased` to initialize opening full goods & empties and move the trip to `on_route`.
- Domain events (`ShouldDispatchAfterCommit`): `TripSettled`, `CreditSaleDeclared`, `ShortageRecoveryRequested`.

## Screens & Field API

- **Field PWA (Salesman)**: `resources/field/views/VanTripView.vue` (`/field/van-trip`) — trip view, opening count confirmation, breakage with photo, expenses, return count entry, sign-off, offline queue fallback, and server-wins conflict diff display.
- **Field PWA (Storekeeper)**: `resources/field/views/VanStorekeeperView.vue` (`/field/van-storekeeper`) — van loading confirmation and return count (full goods + empties by condition).
- **Field API**: `/api/field/v1/van/trips*` (`FieldVanController`), idempotent by `client_uuid` via `IdempotencyService`, returning `conflicts` with `resolution = 'server_wins'` whenever client totals differ from server totals.
- **Back-Office (Cashier)**: `VanSettlementPage` (`/admin/van-settlement`) — line-by-line Decision D13 formula breakdown, credit sale declaration form, variance review, and SoD Rule 8 / supervisor co-sign workflow.

## Permissions

- `van.loads.{view,create,edit,approve,post,reverse,export}`
- `van.settlements.{view,create,edit,approve,post,reverse,export}`

## Settings Keys

- `van_daily_expense_cap` — daily route expense cap (ETB); expenses above cap are flagged `within_cap = false` and excluded until approved.
- `van_cash_limit` — maximum cash a salesman may hold on route before an alert requires same-day banking.
- `tolerance_van_cash` — cash/bank variance tolerance (ETB) above which supervisor co-sign is required.
- `tolerance_van_stock` — stock variance tolerance.
- `tolerance_empties` — empties variance tolerance.
- `empties_expected_ratio` — default `1.0`; used for informational empties variance (owner confirmation pending).
- `van_shortage_policy` — `recover_from_salesman` (default) | `write_off_manager_approval` | `split`.
- `damaged_empties_credit_mode` — `none` | `partial` | `full`.

## Cross-Module Communication

Other modules interact with `Van` only through `Contracts/`, `DTOs/`, and `Events/`.
