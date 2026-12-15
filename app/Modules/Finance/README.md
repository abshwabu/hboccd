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
| `account_mappings` | Editable event-to-account posting overrides (`event_key`, `branch_id`, `debit_account_id`, `credit_account_id`, `params`) |
| `inventory_costs` | Weighted-average unit cost per product per branch (incl. excise & service charge, excl. recoverable VAT) |
| `bank_statement_lines` | Imported/entered bank statement lines for reconciliation against `journal_lines` |
| `operating_expenses` | Operating & petty-cash expenses with receipt attachments, SoD approval, and automatic journal posting |
| `fixed_assets` | Branch-scoped fixed assets register with straight-line monthly depreciation |
| `month_end_closes` | Month-end close checklist sign-offs (`supplier_accounts`, `stock_value`, `empties_value`, `bank_balances`) linked to period lock |

## Services, Contracts & Seeders

- `JournalServiceContract` / `JournalService` — balanced double-entry posting, fiscal period lock enforcement, reversing journals, `closePeriod()`, `lockPeriod()`, `accountIdByCode()`.
- `InventoryCostServiceContract` / `InventoryCostService` — weighted-average inventory cost updates on receipt/issue and separate depot empties valuation at deposit in force.
- `AutoPostingServiceContract` / `AutoPostingService` — idempotent automatic journal posting for GRN, supplier invoice/payment, sales invoice/release (COGS), van settlement (with cash shortage routing), stock adjustments, empties, expenses, and payroll.
- `LedgerAndBankingServiceContract` / `LedgerAndBankingService` — payables summary, branch/bank cashbook, bank statement import & reconciliation, Finance bank payment confirmation (SoD Rule 4), operating expenses & petty cash (SoD), 4-way supplier payment match check, and monthly fixed asset depreciation.
- `FinancialReportingServiceContract` / `FinancialReportingService` — per-branch and consolidated trial balance, income statement, balance sheet, cash flow summary, Ethiopian tax reports (VAT output/input, withholding, excise cost — reports only), and month-end close with period lock.
- `ChartOfAccountsSeeder` — seeds standard Ethiopian beverage trading-company chart (including per-bank-account children), branch cost centres, and FY 2026 monthly periods.

## Screens

- `AccountMappingsPage` (`/admin/finance-account-mappings`) — edit event-to-account posting mappings.
- `FinancialStatementsPage` (`/admin/finance-reports`) — per-branch & consolidated trial balance, income statement, balance sheet, and tax reports.

## Permissions

- `finance.journals.{view,create,post,reverse}`
- `finance.periods.close`
- `finance.receipts.{view,approve,post}`

## Settings Keys

- Uses effective-dated VAT (`vat_rate`), withholding (`withholding_rate`), and excise rates from `Core` / `Catalog`.

## Cross-Module Communication

Other modules interact with `Finance` only through `Contracts/`, `DTOs/`, and `Events/`.
