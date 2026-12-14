# Purchasing Module (Module 05 — Purchasing)

## Responsibility

Owns replenishment suggestions (`PUR-01`), purchase orders, bottler confirmations, supplier invoices, three-way matching, claims/credit notes, supplier payments, and reconciliation (`PUR-01` to `PUR-11`).

## Tables

| Table | Purpose |
| --- | --- |
| `replenishment_flags` | Branch-scoped (`BelongsToBranch`, `Auditable`) manual urgent replenishment flags & override case counts per SKU |
| `purchase_orders` | Branch-scoped (`BelongsToBranch`, `Auditable`) purchase orders numbered via `DocumentNumber::next('purchase_order', ...)` |
| `purchase_order_lines` | PO line items (`qty_cases`, `confirmed_cases`, `received_cases`, `unit_price DECIMAL(18,4)`, `service_charge_per_case DECIMAL(18,2)`, `line_total`, price override audit fields) |
| `purchase_order_empties` | Empty cases / returnable items to be returned to the bottler with the PO |
| `supplier_invoices` | Branch-scoped (`BelongsToBranch`, `Auditable`) bottler/supplier invoices storing system-computed totals `A`–`I` (`payable`), bottler-typed totals, and variance acknowledgement |
| `supplier_invoice_lines` | Invoice lines storing bottler-typed line total, system recomputed total, line difference, excise, and service charge |
| `claims` | Branch-scoped (`BelongsToBranch`, `Auditable`) supplier claims (`shortage`, `damage`, `quality`, `expiry`, batch codes, evidence attachments, deadline) |
| `credit_notes` | Branch-scoped (`BelongsToBranch`, `Auditable`) supplier credit notes linked to claims and applied to supplier invoices |
| `supplier_payments` | Branch-scoped (`BelongsToBranch`, `Auditable`) supplier payments (`cash`, `bank`, `cheque`; `amount_paid = G - H`, `withholding_amount = H`; SoD Rules 3 & 4) |
| `supplier_ledger` | Append-only supplier ledger (Eloquent guards + MySQL/SQLite `BEFORE UPDATE`/`BEFORE DELETE` triggers) recording `invoice`, `credit_note`, `payment`, and `withholding` entries |

## Services, Contracts & DTOs

- `ReplenishmentSuggesterContract` / `ReplenishmentSuggester`:
  - `suggestForBranch($branchId, $options)` -> `list<ReplenishmentSuggestionDTO>` combining Module 02 min/max levels, `available + in_transit` stock, average daily issues from `stock_ledger`, active promotions (`ReplenishmentPromotionProvider`, default `NoOpReplenishmentPromotionProvider`), and manual urgent flags.
  - `setUrgentFlag(...)` and one-click `createDraftPo(...)` (recording `SodActions::PO_PREPARE`).
- `PurchaseOrderServiceContract` / `PurchaseOrderService`:
  - `recalculateTotals()`, `overrideLinePrice()` (authorised role + reason), `check()` / `approve()` (SoD Rule 1 + GM approval when `total_incl_vat > large_order_value` or unusual quantity), `markSent()`, `recordBottlerConfirmation()`, `cancel()`.
  - Module 06 contracts: `assertUnorderedReceiptAllowed($branchId, $grnDocument)` (requires GM-approved `unordered_receipt` Deviation Log) and `recordReceivingProgress($poId, $receivedCasesByProductId)`.
  - `PurchaseOrder` implements `App\Support\Contracts\Printable` (`documents::prints.purchase-order`).
- `SupplierInvoiceServiceContract` / `SupplierInvoiceService`:
  - `register()`, `recompute()` (delegating to Module 02 `SupplierInvoiceCalculatorContract` to store both bottler-typed and system-computed `A`–`I` totals), `acknowledgeDifference()` (required by Finance with reason when variance exceeds `tolerance_price_difference`), and `approve()`.
- `GoodsReceivedLookup` contract (default `NullGoodsReceivedLookup`, real implementation bound by Module 06 Receiving).
- `ThreeWayMatcherContract` / `ThreeWayMatcher` — compares PO, GRN accepted, and invoiced quantities per SKU (SoD Rule 3 enforced); blocks invoice approval until mismatches are closed by a claim or credit note.
- `ClaimServiceContract` / `ClaimService::createFromDiscrepancy(...)` (entry point for Module 06) + `recordCreditNote(...)` + scheduled `NotifyExpiringClaimsJob`.
- `SupplierPaymentServiceContract` / `SupplierPaymentService` (`create`, `approve`, `markPaid`, `reconcileMonth`) enforcing `payable = G - H`, bank/cheque reference requirement, and SoD Rules 3 & 4.

## Domain Events (`ShouldDispatchAfterCommit`)

- `PurchaseOrderApproved`, `SupplierInvoiceRegistered`, `SupplierPaymentPaid`, `ClaimCreated`.

## Filament Screens

- `ReplenishmentPage` (`/admin/replenishment`, Purchasing group) showing suggestions, reasons, configurable lookback window, and one-click **Create Draft PO**.
- `PurchaseOrderResource` (`/admin/purchase-orders`, Purchasing group) with lines, empties-to-return, and `Check` / `Approve` workflow actions.
- `SupplierInvoiceResource` (`/admin/supplier-invoices`, Purchasing group) with A–I tax breakdown, variance badges, `Acknowledge Diff`, and `Approve` actions.
- `ClaimResource` (`/admin/claims`, with `AttachmentUpload` evidence photos) and `CreditNoteResource` (`/admin/credit-notes`).
- `SupplierPaymentResource` (`/admin/supplier-payments`) and `SupplierReconciliationPage` (`/admin/supplier-reconciliation`).

## Permissions & Settings Keys

- Permissions: `purchasing.purchase_orders.{view,create,edit,approve,post,reverse,export,view_cost}`, `purchasing.bottler_invoices.{view,create,edit,approve,post,reverse,export,view_cost}`.
- Effective-dated settings keys (`SettingsContract`):
  - `large_order_value` — branch threshold above which PO approval requires `Owner/General Manager`.
  - `tolerance_price_difference` — maximum allowed ETB variance between bottler-typed and system-computed invoice figures before Finance must record an acknowledgement reason.
  - `vat_rate`, `withholding_rate` — tax rates applied via Module 02 `SupplierInvoiceCalculatorContract`.
  - `unusual_order_pct` — percentage above historical branch average that flags a PO for GM approval (default `50`).
  - `claim_period_days` — days from delivery date to compute claim submission deadline (default `7`).
  - `replenishment_lookback_days` (default `30`), `replenishment_lead_time_days` (default `5`).

## Cross-Module Communication

Other modules interact with `Purchasing` only through `Contracts/`, `DTOs/`, and `Events/`.
