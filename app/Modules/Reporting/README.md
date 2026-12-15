# Reporting Module (Module 16 — Reports and Dashboards)

## Responsibility

Provides the reporting framework (`ReportDefinition`, `ReportRegistryContract`, `ReportRunnerContract`), generic Filament report viewer, Excel (`maatwebsite/excel`) and PDF (`barryvdh/laravel-dompdf`) exports, queued heavy-report execution with user notifications, and consolidated vs branch-scoped reporting with `view_cost` column protection.

## Contracts & DTOs

- `Contracts\ReportDefinition`: standard interface for all reports (`key()`, `title()`, `permission()`, `columns()`, `query(ReportFilters)`, `summary(rows, filters)`, `isHeavy(filters)`).
- `Contracts\ReportRegistryContract` / `Services\ReportRegistry`: registers and resolves report definitions filtered by user permissions.
- `Contracts\ReportRunnerContract` / `Services\ReportRunner`: executes reports with branch/consolidated access checks, `reporting.reports.view_cost` column & summary stripping, deterministic sorting, Excel/PDF exports, and queued `GenerateHeavyReportJob` for heavy reports (> 93 days date span or report-defined heavy flag).
- `Contracts\OwnerDashboardContract` / `Services\OwnerDashboardService`: aggregates sales by branch & channel (period vs previous), cash/bank position, stock value, receivables & overdue, empties exposure (customer & bottler in cases and ETB), open claims, pending approvals/deviations, and KPI tiles from `kpi_snapshots` (count accuracy 99%, breakage 0.5%, FEFO 100%, GRN timeliness 95%, empties variance 1%).
- `Contracts\ReportSubscriptionServiceContract` / `Services\ReportSubscriptionService` + `RunScheduledReportsCommand` (`reports:deliver-scheduled`): email subscriptions (`daily`, `weekly`, `monthly`) as PDF or Excel (`ScheduledReportMail`), with `seedDefaults()` pre-configuring the weekly near-expiry list (`ops.near_expiry`) to Sales and the monthly KPI pack (`ops.count_accuracy`, consolidated) to the Owner.
- `DTOs\ReportFilters`, `DTOs\ReportColumn`, `DTOs\ReportResult`.

## Screens

- `Filament\Pages\OwnerDashboardPage` (`/admin/owner-dashboard`, navigation group `Reports`): executive owner dashboard with branch or consolidated scope.
- `Filament\Pages\ReportViewerPage` (`/admin/reports`, navigation group `Reports`): renders any registered report with date range, branch/consolidated scope, sorting, totals, drill-down links, and Excel/PDF export actions.

## Report Catalogue (57 Registered Reports)

- **Operations (13)**: `ops.stock_on_hand`, `ops.stock_by_status`, `ops.stock_ledger`, `ops.near_expiry`, `ops.low_and_overstock`, `ops.fefo_compliance`, `ops.count_accuracy`, `ops.variances_by_reason`, `ops.quarantine_register`, `ops.claims_and_credit_notes_aging`, `ops.grn_timeliness`, `ops.breakage_rate`, `ops.adjustments_by_value`.
- **Sales (11)**: `sales.by_sku` (with `view_cost`-protected COGS & margin), `sales.by_customer`, `sales.by_route`, `sales.by_salesman`, `sales.by_channel`, `sales.depot_daily_closing`, `sales.van_settlement_summary`, `sales.price_tier_usage`, `sales.promotion_performance`, `sales.paid_uncollected_orders`, `sales.voids_and_reversals`.
- **Credit (6)**: `credit.aging`, `credit.blocked_customers`, `credit.exposure_vs_limit`, `credit.collections`, `credit.bounced_cheques`, `credit.customer_statement_summary`.
- **Empties (5)**: `empties.customer_balances`, `empties.bottler_balance`, `empties.weekly_reconciliation_history`, `empties.variance_by_van`, `empties.damaged_and_rejected`.
- **Finance (12)**: `finance.supplier_statement`, `finance.payables_aging`, `finance.vat`, `finance.withholding`, `finance.excise_cost`, `finance.cashbook`, `finance.bank_reconciliation`, `finance.trial_balance`, `finance.income_statement`, `finance.balance_sheet`, `finance.stock_and_empties_valuation`, `finance.expenses_by_category`.
- **HR & Fleet (5)**: `hr.payroll_register`, `hr.attendance_and_leave`, `hr.licence_expiry`, `fleet.vehicle_cost_and_fuel`, `fleet.maintenance_due`.
- **Control (5)**: `control.sod_refusals`, `control.deviation_log`, `control.audit_trail`, `control.document_number_gaps`, `control.late_entries`.

## Tables

| Table | Purpose |
| --- | --- |
| `report_subscriptions` | Scheduled email report subscriptions (`daily\|weekly\|monthly`, `pdf\|xlsx`, branch or consolidated) |
| `kpi_snapshots` (read from `Warehouse`) | Monthly branch KPI scorecards (`count_accuracy`, `breakage_rate`, `fefo_compliance`, `grn_timeliness`, `empties_variance`) |

## Notifications & Jobs

- `Jobs\GenerateHeavyReportJob` (`ShouldQueue`) — executes heavy reports (> 93 days or report-defined) asynchronously and notifies the requesting user via `Notifications\ReportExportReadyNotification`.
- `Mail\ScheduledReportMail` — delivers scheduled PDF/Excel reports via email.

## Permissions

- `reporting.reports.{view,export,view_cost}`

## Settings Keys

- None module-specific; uses `Core` branch/role access rules and `kpi_snapshots` targets.

## Cross-Module Communication

Other modules register their `ReportDefinition` implementations via `ReportRegistryContract` or expose read models consumed by `Reporting` definitions.
