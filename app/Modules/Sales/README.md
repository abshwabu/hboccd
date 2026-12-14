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

## Permissions

- `sales.orders.{view,create,edit,approve,post,reverse,export}`
- `sales.invoices.{view,create,edit,approve,post,reverse,export}`
- `finance.receipts.{view,create,post}`

## Cross-Module Communication

Other modules interact with `Sales` only through `Contracts/`, `DTOs/`, and `Events/`.
