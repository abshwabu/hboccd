# Sales Module (Module 09 — Depot Sales)

## Responsibility

Owns the depot counter sales flow end-to-end: customer queue, customer eligibility & credit gate, sales orders, three-line sales invoices (full goods + returnable deposit - empties credit), payments & allocations (cash, bank, cheque, prepaid, credit — strictly no mobile money), release gate pass header, and daily cashier closing (`DEP-01` to `DEP-14`, `CUS-02` basics).

## Tables

| Table | Purpose |
| --- | --- |
| `queue_tickets` | Branch-scoped counter queue (`number`, `customer_id`, `walk_in_id_number`, `issued_at`, `status`: `waiting\|serving\|completed\|cancelled`) |
| `sales_orders` / `sales_order_lines` | Branch-scoped orders (`entered\|reserved\|invoiced\|paid\|picked\|verified\|loaded\|released\|closed\|void`) with 4dp `unit_price_pre_vat`, `price_source` (`tier\|fixed\|standard`), `vat`, `line_total`, and optional `promotion_id` |
| `sales_invoices` / `sales_invoice_lines` | Branch-scoped (`BelongsToBranch`, `Auditable`, `PostableDocument`, `Printable`) three-line invoices (`goods\|deposit\|empties_credit`), `channel` (`depot\|delivery\|van_credit`), `fs_number`, `goods_pre_vat`, `vat_total`, `goods_incl_vat`, `deposit_total`, `empties_credit_total`, `net_due` |
| `payments` / `payment_allocations` | Branch-scoped receipts (`cash\|bank\|cheque\|prepaid\|credit` — mobile money rejected), `bank_account_id`, `transaction_ref`, `status` (`unconfirmed\|confirmed`), and per-invoice allocations |
| `gate_passes` | Branch-scoped release gate pass header (`issued\|verified\|exited\|cancelled`; full dispatch flow in Module 10) |
| `day_closings` | Branch-scoped daily cashier & bank reconciliation (`expected_cash`, `counted_cash`, `expected_bank`, `confirmed_bank`, `checklist_run_id`, `cashier_id`, `supervisor_id`, `closed_at`) |

## Services & Contracts

- `DepotSalesServiceContract` / `DepotSalesService`:
  - `checkIn()` — counter queue ticket (walk-ins must provide an ID number).
  - `customerCheck()` — walk-ins get no credit; accounts show status, credit position, empties balance, and active promotions.
  - `createOrder()` & `recordPriceDispute()` — resolves prices strictly from `PriceResolverContract` (never editable at counter), applies `PromotionApplier`, reserves stock FEFO via `StockService::reserve`.
  - `processEmptiesReturn()` — rejects broken & foreign empties, credits good empties via `EmptiesService::creditReturn`.
  - `createInvoice()` — three-line invoice (full goods + deposit via `DepositResolverContract` - empties credit) with searchable `fs_number`.
  - `recordPayment()` & `confirmBankPayment()` — enforces allowed methods (`cash|bank|cheque|prepaid|credit`, no mobile money); bank payments remain `unconfirmed` until Finance confirms; optional manager exception when `allow_unconfirmed_bank_release` is on.
  - `releaseOrder()` — enforces payment/credit gate, `CollectorGuard` (authorised collectors + ID check tick), `PickListFactory` (`demo_instant_dispatch` default), delivery note signoff, FEFO stock issue, invoice posting, empties balance update, and `GatePass` creation.
  - `uncollectedPaidOrders()` & `NotifyUncollectedOrdersJob` (scheduled hourly) — tracks paid-but-uncollected orders past `uncollected_order_hours`.
  - `voidOrder()` — requires supervisor approval (SoD Rule 9: creator cannot approve) and releases reserved stock.
- `CreditPolicyContract` / `CreditPolicy` — blocks walk-ins, non-active/credit-blocked accounts, over-limit exposure, and any invoice overdue beyond `terms_days`.
- `DayClosingServiceContract` / `DayClosingService` — computes expected vs counted cash/bank & variance, attaches `day_closing` checklist run, and enforces SoD Rule 7 (supervisor co-sign).
- Cross-module extension contracts owned here: `PromotionApplier` (default `NullPromotionApplier`; Module 12 overrides), `PickListFactory` (default `DefaultPickListFactory`; Module 10 overrides), `CollectorGuard` (default `DefaultCollectorGuard`).

## Domain Events (Dispatched After Commit)

- `SalesInvoicePosted`, `PaymentReceived`, `PaymentConfirmed`, `SaleReleased`, `DayClosed`.

## Settings Keys

- `allow_unconfirmed_bank_release` (bool, default `false`, branch-scoped)
- `demo_instant_dispatch` (bool, default `false`, branch-scoped)
- `uncollected_order_hours` (int, default `24`, branch-scoped)

## Filament Screens & Printable Contracts

- `CashierPosPage` (`/admin/cashier-pos`, `Sales` group) — fast keyboard-entry, barcode-friendly lookup (Invoice #, FS #, Walk-in ID), quick payment recording (no mobile money), and paid-but-uncollected orders list.
- `SalesOrderResource` (`/admin/sales-orders`, `Sales` group) — Order Desk with counter order creation, price dispute logging, invoice generation, and release action.
- `SalesInvoiceResource` (`/admin/sales-invoices`, `Sales` group) — three-line invoice register with searchable `fs_number`.
- `BankConfirmationQueuePage` (`/admin/bank-confirmation-queue`, `Sales` group) — Finance queue of unconfirmed bank payments with one-click confirmation against statement.
- `DayClosingResource` (`/admin/day-closings`, `Sales` group) — Supervisor day closing screen with expected vs counted cash/bank, variance, 6-item `day_closing` checklist, and SoD Rule 7 co-sign.
- `Printable` contract implemented on `SalesInvoice` (`sales.invoice`) and `GatePass` (`sales.gate-pass`).
- Field API: idempotent `POST /api/field/v1/sales-orders` (`FieldSalesOrderController`, protected by `auth:sanctum` and `idempotent` middleware).

## Permissions

- `sales.orders.{view,create,edit,approve,post,reverse,export}`
- `sales.invoices.{view,create,edit,approve,post,reverse,export}`
- `finance.receipts.{view,create,post}`

## Cross-Module Communication

Other modules interact with `Sales` only through `Contracts/`, `DTOs/`, and `Events/`.
