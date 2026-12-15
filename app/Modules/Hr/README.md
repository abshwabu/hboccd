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

## Services, Contracts & Importers

- `EmployeeServiceContract` / `EmployeeService` — create, bidirectional ERP user linking, termination (deactivates linked user), and sensitive-field redaction restricted to `HR Officer` and `Owner/General Manager`.
- `AttendanceLeaveServiceContract` / `AttendanceLeaveService` — daily attendance entry & CSV import, leave requests with balance check, SoD-enforced leave approval (auto-deducts balance & marks attendance), and shift assignments.
- `EmployeesImportDefinition` (`hr.employees`) — registered in `ImportRegistryContract` for idempotent spreadsheet imports.

## Permissions

- `hr.employees.{view,create,edit}`
- Sensitive fields (`id_number`, `bank_account_ref`, `pension_no`, `base_salary`) restricted to `HR Officer` and `Owner/General Manager`.

## Cross-Module Communication

Other modules interact with `Hr` only through `Contracts/`, `DTOs/`, and `Events/`.
