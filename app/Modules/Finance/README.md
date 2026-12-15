# Finance Module (Module 13 — Finance and Accounting)

## Responsibility

Owns double-entry accounting, chart of accounts, cost centres, fiscal years & period locking, automatic event-driven journals, payables/receivables sub-ledgers, cash & bank, Ethiopian tax reports, inventory & empties valuation, expenses, month-end close, and per-branch + consolidated financial statements (`FIN-01` to `FIN-13`).

## Tables

| Table | Purpose |
| --- | --- |
| `accounts` | Configurable chart of accounts (`code`, `name`, `type`: `asset\|liability\|equity\|income\|expense`, `parent_id`, `bank_account_id`, `is_postable`, `is_active`) |
| `cost_centres` | Branch-scoped (`BelongsToBranch`) cost centres per channel (`depot\|van\|delivery\|admin`) |
| `fiscal_years` / `fiscal_periods` | Configurable fiscal calendar with period status (`open\|closed\|locked`) |
| `journals` / `journal_lines` | Append-only double-entry ledger with DB CHECK + service enforcement (`debits = credits > 0`) and reversing journals |

## Services, Contracts & Seeders

- `JournalServiceContract` / `JournalService` — balanced double-entry posting, fiscal period lock enforcement, reversing journals, `closePeriod()`, `lockPeriod()`, `accountIdByCode()`.
- `ChartOfAccountsSeeder` — seeds standard Ethiopian beverage trading-company chart (including per-bank-account children), branch cost centres, and FY 2026 monthly periods.

## Permissions

- `finance.journals.{view,create,post,reverse}`
- `finance.periods.close`

## Cross-Module Communication

Other modules interact with `Finance` only through `Contracts/`, `DTOs/`, and `Events/`.
