# HR Module (Module 14 — HR and Payroll)

## Responsibility

Owns employee records, attendance and leave, payroll with configurable Ethiopian tax and pension tables (no hard-coded tax rates), payslips, van shortage deductions, driver licences and safety records (`HRM-01` to `HRM-06`).

## Tables

| Table | Purpose |
| --- | --- |
| `employees` | Branch-scoped (`BelongsToBranch`, `Auditable`) employee master (`employee_no`, `position`, `department`, `hire_date`, `status`: `active\|on_leave\|terminated`, `user_id`, sensitive ID/bank/pension/salary fields); never deleted |
| `attendance_records` | Daily attendance (`present\|absent\|late\|leave\|holiday`, `hours`, `source`: `manual\|import`) |
| `leave_types` / `leave_balances` / `leave_requests` | Paid/unpaid leave types, annual/carry-over balances, and SoD-enforced leave approval workflow |
| `shifts` / `shift_assignments` | Branch shifts and effective-dated employee shift assignments |
| `pay_components` / `income_tax_bands` / `pension_rates` / `overtime_rules` | Effective-dated payroll configuration tables (zero hard-coded tax rates) |
| `salary_structures` / `loans_advances` / `hr_shortage_recoveries` | Employee pay structures, active loans/advances, and HR-approved Module 11 van shortage recoveries |
| `payroll_runs` / `payslips` | Monthly payroll runs (`draft\|calculated\|approved\|posted`) and `Printable` payslips |
| `licences` / `ppe_issues` / `training_records` / `fire_drills` / `sales_targets` | Forklift/driving licences with expiry checks, PPE issues, safety training, twice-a-year fire drills, and salesman monthly targets |

## Services, Contracts, Events & Importers

- `EmployeeServiceContract` / `EmployeeService` — create, bidirectional ERP user linking, termination (deactivates linked user), and sensitive-field redaction restricted to `HR Officer` and `Owner/General Manager`.
- `AttendanceLeaveServiceContract` / `AttendanceLeaveService` — daily attendance entry & CSV import, leave requests with balance check, SoD-enforced leave approval (auto-deducts balance & marks attendance), and shift assignments.
- `PayrollCalculator` — pure deterministic payroll calculator (progressive tax bands, pension, loans, approved shortages, half-up 2-decimal rounding).
- `PayrollRunServiceContract` / `PayrollRunService` — calculates runs with exception flagging (`negative_net`, `missing_attendance`), enforces SoD on approval, marks loans/shortages deducted on post, and dispatches `PayrollPosted`.
- `RecordHrShortageOnVanShortage` — listens to Module 11 `ShortageRecoveryRequested` and creates pending `hr_shortage_recoveries` requiring approval before deduction.
- `EmployeesImportDefinition` (`hr.employees`) — registered in `ImportRegistryContract` for idempotent spreadsheet imports.

## Permissions

- `hr.employees.{view,create,edit}`
- Sensitive fields (`id_number`, `bank_account_ref`, `pension_no`, `base_salary`) restricted to `HR Officer` and `Owner/General Manager`.

## Screens & Field API

- `HrDashboardPage` (`/admin/hr-dashboard`) — headcount by branch, expiring licences, pending leave count, and recent payroll runs.
- `MyPayslipsView.vue` (`/field/my-payslips`) + `GET /api/field/v1/hr/my-payslips` (`FieldPayslipController`) — read-only employee self-view of their own posted payslips.

## Settings Keys

- No statutory tax or pension rates are hard-coded; all bands and rates live in effective-dated `income_tax_bands`, `pension_rates`, `pay_components`, and `overtime_rules` tables.

## Cross-Module Communication

Other modules interact with `Hr` only through `Contracts/`, `DTOs/`, and `Events/`.
