# Purchasing Module (Module 05 — Purchasing)

## Responsibility

Owns replenishment suggestions (`PUR-01`), purchase orders, bottler confirmations, supplier invoices, three-way matching, claims/credit notes, supplier payments, and reconciliation (`PUR-01` to `PUR-11`).

## Tables

| Table | Purpose |
| --- | --- |
| `replenishment_flags` | Branch-scoped (`BelongsToBranch`, `Auditable`) manual urgent replenishment flags & override case counts per SKU |
| `purchase_orders` | Branch-scoped (`BelongsToBranch`, `Auditable`) purchase orders numbered via `DocumentNumber::next('purchase_order', ...)` |
| `purchase_order_lines` | PO line items (`qty_cases`, `confirmed_cases`, `received_cases`, `unit_price DECIMAL(18,4)`, `service_charge_per_case DECIMAL(18,2)`) |

## Services, Contracts & DTOs

- `ReplenishmentSuggesterContract` / `ReplenishmentSuggester`:
  - `suggestForBranch($branchId, $options)` -> `list<ReplenishmentSuggestionDTO>` combining Module 02 min/max levels, `available + in_transit` stock, average daily issues from `stock_ledger`, active promotions (`ReplenishmentPromotionProvider`, default `NoOpReplenishmentPromotionProvider`), and manual urgent flags.
  - `setUrgentFlag(...)` and one-click `createDraftPo(...)` (recording `SodActions::PO_PREPARE`).

## Filament Screens

- `ReplenishmentPage` (`/admin/replenishment`, Purchasing group) showing suggestions, reasons, configurable lookback window, and one-click **Create Draft PO**.

## Permissions & Settings Keys

- Permissions: `purchasing.purchase_orders.{view,create,edit,approve,post,reverse,export,view_cost}`, `purchasing.bottler_invoices.*`.
- Settings keys (optional overrides): `replenishment_lookback_days` (default `30`), `replenishment_lead_time_days` (default `5`).

## Cross-Module Communication

Other modules interact with `Purchasing` only through `Contracts/`, `DTOs/`, and `Events/`.
