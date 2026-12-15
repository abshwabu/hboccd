# Reporting Module (Module 16 — Reports and Dashboards)

## Responsibility

Provides the reporting framework (`ReportDefinition`, `ReportRegistryContract`, `ReportRunnerContract`), generic Filament report viewer, Excel (`maatwebsite/excel`) and PDF (`barryvdh/laravel-dompdf`) exports, queued heavy-report execution with user notifications, and consolidated vs branch-scoped reporting with `view_cost` column protection.

## Contracts & DTOs

- `Contracts\ReportDefinition`: standard interface for all reports (`key()`, `title()`, `permission()`, `columns()`, `query(ReportFilters)`, `summary(rows, filters)`, `isHeavy(filters)`).
- `Contracts\ReportRegistryContract` / `Services\ReportRegistry`: registers and resolves report definitions filtered by user permissions.
- `Contracts\ReportRunnerContract` / `Services\ReportRunner`: executes reports with branch/consolidated access checks, `reporting.reports.view_cost` column & summary stripping, deterministic sorting, Excel/PDF exports, and queued `GenerateHeavyReportJob` for heavy reports (> 93 days date span or report-defined heavy flag).
- `Contracts\OwnerDashboardContract` / `Services\OwnerDashboardService`: aggregates sales by branch & channel (period vs previous), cash/bank position, stock value, receivables & overdue, empties exposure (customer & bottler in cases and ETB), open claims, pending approvals/deviations, and KPI tiles from `kpi_snapshots` (count accuracy 99%, breakage 0.5%, FEFO 100%, GRN timeliness 95%, empties variance 1%).
- `DTOs\ReportFilters`, `DTOs\ReportColumn`, `DTOs\ReportResult`.

## Screens

- `Filament\Pages\OwnerDashboardPage` (`/admin/owner-dashboard`, navigation group `Reports`): executive owner dashboard with branch or consolidated scope.
- `Filament\Pages\ReportViewerPage` (`/admin/reports`, navigation group `Reports`): renders any registered report with date range, branch/consolidated scope, sorting, totals, drill-down links, and Excel/PDF export actions.

## Permissions

- `reporting.reports.{view,export,view_cost}`

## Cross-Module Communication

Other modules register their `ReportDefinition` implementations via `ReportRegistryContract` or expose read models consumed by `Reporting` definitions.
