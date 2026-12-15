# Credit Module (Module 12 — Credit, Collections, Returns and Promotions)

## Responsibility

Owns customer credit control, automatic blocking and single-use credit exceptions, periodic account reviews, collections and allocation, cheque register, prepaid balances, aging/statements, customer returns through quarantine, and the promotions engine (`CUS-01` to `CUS-09`, rule 4.5).

## Tables

| Table | Purpose |
| --- | --- |
| `credit_exceptions` | Branch-scoped (`BelongsToBranch`, `Auditable`) single-use (default) credit exceptions (`customer_id`, `invoice_id`, `requested_by`, `approved_by`, `reason`, `expires_at`, `consumed_at`, `status`) |
| `customers` (additive columns) | `next_review_date`, `last_reviewed_at` for periodic account review workflow |

## Services, Contracts & Commands

- `CreditControlServiceContract` / `CreditControlService` — credit exception request & SoD-enforced approval, `evaluateBranch()`, `unblockOnPayment()`, `accountsDueForReview()`, `completeAccountReview()`.
- `EnrichedCreditPolicy` (implements `Sales\Contracts\CreditPolicyContract`) — blocks walk-ins, evaluates open exposure + new invoice against `credit_limit`, instantly auto-blocks overdue accounts at invoice time, and consumes single-use approved exceptions.
- `php artisan credit:evaluate {--branch=}` — nightly command to set or clear `customers.credit_blocked_at`.

## Screens

- `AccountReviewPage` (`/admin/credit-account-reviews`) — task list of accounts due for periodic review and pending credit exceptions with SoD-enforced manager approval.

## Permissions

- `credit.accounts.{view,create,edit,approve}`

## Cross-Module Communication

Other modules interact with `Credit` only through `Contracts/`, `DTOs/`, and `Events/`.
