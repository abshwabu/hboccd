# Credit Module (Module 12 — Credit, Collections, Returns and Promotions)

## Responsibility

Owns customer credit control, automatic blocking and single-use credit exceptions, periodic account reviews, collections and allocation, cheque register, prepaid balances, aging/statements, customer returns through quarantine, and the promotions engine (`CUS-01` to `CUS-09`, rule 4.5).

## Tables

| Table | Purpose |
| --- | --- |
| `credit_exceptions` | Branch-scoped (`BelongsToBranch`, `Auditable`) single-use (default) credit exceptions (`customer_id`, `invoice_id`, `requested_by`, `approved_by`, `reason`, `expires_at`, `consumed_at`, `status`) |
| `cheques` | Branch-scoped (`BelongsToBranch`, `Auditable`) cheque register (`cheque_no`, `bank`, `amount`, `received_at`, `due_date`, `status`: `received\|deposited\|cleared\|bounced`) |
| `customer_prepaid_entries` | Append-only prepaid balance ledger (`customer_id`, `amount`, `running_balance`, `document_type`, `document_id`, `document_no`) |
| `customer_returns` | Branch-scoped (`BelongsToBranch`, `Auditable`) customer returns (`return_no`, `reason`: `delivery_error\|transit_damage\|quality_defect`, `evidence_attachments`, `status`: `requested\|approved\|received\|decided\|credited\|rejected`, `quarantine_case_ids`, `credit_note_no`) |
| `promotions` | Promotional rules (`rule_type`: `percent_discount\|free_cases\|fixed_price`, `params` JSON, `product_scope`, `customer_scope`, `priority`, `stackable = false`, `status`) |
| `customers` (additive columns) | `next_review_date`, `last_reviewed_at` for periodic account review workflow |
| `payment_allocations` (additive column) | `allocation_reason` for manual allocations |

## Services, Contracts & Commands

- `CreditControlServiceContract` / `CreditControlService` — credit exception request & SoD-enforced approval, `evaluateBranch()`, `unblockOnPayment()`, `accountsDueForReview()`, `completeAccountReview()`.
- `CollectionServiceContract` / `CollectionService` — cash/bank/cheque receipts for old debts (oldest open invoices first; manual allocation requires `allocation_reason`), Finance bank receipt confirmation, cheque deposit/clear/bounce (reverses allocation, recreates debt, blocks customer), and active authorised collectors lookup.
- `PrepaidLedgerServiceContract` / `PrepaidLedgerService` — row-locked transactional prepaid deposits and invoice draws (cannot go negative).
- `AgingStatementServiceContract` / `AgingStatementService` — receivables aging (`current`, `1-30`, `31-60`, `61-90`, `over 90`) with invoice drill-down, customer statements (invoices, receipts, cheques, empties balance in cases & ETB), and overdue reminders.
- `SmsGatewayContract` / `NullSmsGateway` — SMS interface for optional customer reminders (default no-op until a provider is configured).
- `EnrichedCreditPolicy` (implements `Sales\Contracts\CreditPolicyContract`) — blocks walk-ins, evaluates open exposure + new invoice against `credit_limit`, instantly auto-blocks overdue accounts at invoice time, and consumes single-use approved exceptions.
- `php artisan credit:evaluate {--branch=}` — nightly command to set or clear `customers.credit_blocked_at`.
- `php artisan credit:send-reminders {--branch=} {--notify-customers}` — scheduled overdue reminders to credit officers and optionally customers.

## Screens

- `AccountReviewPage` (`/admin/credit-account-reviews`) — task list of accounts due for periodic review and pending credit exceptions with SoD-enforced manager approval.
- `CollectionsAndChequesPage` (`/admin/credit-collections`) — blocked customers list, receipts & allocation form, and cheque register (`clear`/`bounce` actions).
- `AgingAndStatementsPage` (`/admin/credit-aging-statements`) — branch receivables aging buckets (`current`, `1-30`, `31-60`, `61-90`, `over 90`) and customer statement viewer (with empties balance).
- `CustomerReturnsPage` (`/admin/credit-returns`) — customer returns approval and post-decision credit note issuance.
- `PromotionsManagerPage` (`/admin/credit-promotions`) — create, activate, and pause non-stacking promotions.

## Permissions

- `credit.accounts.{view,create,edit,approve}`
- `parties.customers.view` / `finance.receipts.{view,approve,post}`

## Settings Keys

- `returns_window_hours` — default `48` hours; maximum elapsed time after invoice posting to accept a customer return (`CUS-07`).

## Cross-Module Communication

Other modules interact with `Credit` only through `Contracts/`, `DTOs/`, and `Events/`.
