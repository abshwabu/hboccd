# Core Module (Module 01 — Access and Control)

## Responsibility

Control backbone for Haji Buno OCCD ERP covering FND-01 through FND-13: branches, extended users, authentication (username/phone, lockout, password policy, session timeout, optional TOTP 2FA), branch context & `BelongsToBranch`, branch-scoped roles & permissions, effective-dated settings, row-locked document numbering & gap detection, immutable postable documents & linked reversals, multi-step approval engine, 10-rule Separation-of-Duties engine, append-only audit trail, deviation logs, private attachments, notifications, retention (`Archivable`), and downtime backdating.

## Tables

| Table | Purpose |
| --- | --- |
| `branches` | Branch master (`SHA` Shashemene, `KOF` Kofele) |
| `users` (extended) | `username`, `phone`, `is_active`, `last_login_at`, `employee_id`, `failed_login_attempts`, `locked_until`, `two_factor_secret`, `two_factor_confirmed_at` |
| `branch_user` | User-to-branch membership with `is_default` |
| `role_assignments` | Branch-scoped user role assignments (`branch_id = null` = all branches) |
| `setting_definitions` | Setting metadata, type, default, validation rules, branch scope flag |
| `settings` | Effective-dated setting values with change history (`effective_from`, `effective_to`, `changed_by`) |
| `document_sequences` | Row-locked branch-scoped sequences (`SHA-PO-000123`) |
| `document_numbers` | Issued document number ledger for gap detection |
| `document_reversals` | Append-only linked reversal records (`reason`, `reversed_by`, `approved_by`, `reversed_at`) |
| `approval_rules` | Value-tiered approval rules (`DECIMAL(18,2)` min/max, ordered role steps) |
| `approval_requests` | Polymorphic approval requests (`pending`, `approved`, `rejected`) |
| `approval_steps` | Sequential approval steps per request |
| `document_actions` | Append-only SoD action chain ledger (`chain_key`, `action_key`, `user_id`) |
| `audit_logs` | Append-only audit trail protected by DB `UPDATE`/`DELETE` triggers |
| `deviation_logs` | Process deviation requests & approvals (`Deviations::require(...)`) |
| `attachments` | Private-disk polymorphic attachments with image thumbnails (`Archivable`) |
| `notifications` | In-app database notifications for Filament bell and Field PWA |

## Services & Contracts

- `BranchContextContract` / `BranchContext` — active branch resolution & read-only Consolidated mode.
- `AccessServiceContract` / `AccessService` & `PermissionRegistry::register()` — branch-scoped RBAC wired into `Gate` & Filament policies.
- `SettingsContract` / `SettingsService` / `Settings::get(key, branchId, date)` & `SettingRegistry::register()`.
- `DocumentNumberContract` / `DocumentNumberService` / `DocumentNumber::next(type, branchId)` & `DocumentGapDetector` (`php artisan core:document-gaps`).
- `ReversalApprovalCheckerContract` / `DefaultReversalApprovalChecker` & `App\Support\Concerns\PostableDocument`.
- `ApprovalServiceContract` / `ApprovalService` / `Approvals::request|approve|reject()`.
- `SeparationOfDutiesContract` / `SeparationOfDutiesService` / `SeparationOfDuties::assert()` & `SodActions` constants (`config/sod.php`).
- `AuditLoggerContract` / `AuditLogger` & `App\Support\Concerns\Auditable`.
- `DeviationServiceContract` / `DeviationService` / `Deviations::require|request|approve|reject()`.
- `AttachmentService` & `App\Modules\Core\Filament\Components\AttachmentUpload`.
- `NotificationServiceContract` / `NotificationService` & `SmsChannelContract` (`LogSmsChannel`).
- `AuthService`, `PasswordPolicy`, `TotpService`, `ApplyBranchAndSessionPolicy`.

## Events (All `ShouldDispatchAfterCommit`)

- `App\Modules\Core\Events\DocumentPosted`
- `App\Modules\Core\Events\DocumentReversed`
- `App\Modules\Core\Events\ApprovalRequested`
- `App\Modules\Core\Events\ApprovalCompleted`

## Permissions

Naming: `module.resource.action` (`view`, `create`, `edit`, `approve`, `post`, `reverse`, `export`, `view_cost`).

- Core permissions: `core.{branches,users,roles,settings,approval_rules,audit_logs,deviations}.{view,create,edit,approve,export}` and `core.downtime.backdate`.
- 16 official roles seeded by `RolesAndPermissionsSeeder`.

## Settings Keys

- **Tax**: `vat_rate` (`15`), `withholding_rate` (`3`), `excise_soft_drink` (`25`), `excise_carbonated_water` (`10`)
- **Warehouse**: `grn_post_deadline_hours` (`4`), `near_expiry_days` (`[30, 15]`), `returns_window_hours` (`48`), `empties_variance_pct` (`1`), `stock_count_accuracy_target` (`99`), `breakage_target_pct` (`0.5`), `fefo_target_pct` (`100`), `interbranch_transfers_enabled` (`false`), `damaged_empties_credit_mode` (`none`)
- **Security**: `session_timeout_minutes` (`120`), `reversal_requires_supervisor_approval` (`false`)
- **Limits**: `large_order_value`, `adjustment_gm_limit`, `van_daily_expense_cap`, `van_cash_limit` (all `null` until configured)
- **Tolerances**: `tolerance_receiving`, `tolerance_count`, `tolerance_van_stock`, `tolerance_van_cash`, `tolerance_empties`, `tolerance_price_difference` (all `null` until configured)

## Filament Screens & Field API

- **Admin**: Custom Login (`/admin/login`), Top-Bar Branch Switcher (`POST /admin/branch-context`), `BranchResource`, `UserResource` (with per-branch role assignments), `RolePermissionMatrix`, `SettingsPage`, `ApprovalRuleResource`, `AuditLogResource` (read-only + CSV export), `DeviationLogResource`, `DocumentGapReport`, `DowntimeAuditReport`, and in-app notification bell.
- **Field API**: `POST /api/field/v1/auth/login`, `POST /api/field/v1/attachments`, `GET /api/field/v1/notifications`, `POST /api/field/v1/notifications/{id}/read`.
