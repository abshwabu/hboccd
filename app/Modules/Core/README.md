# Core Module

## Responsibility

Owns the access and control backbone for Haji Buno OCCD ERP: branches, extended users, authentication (username/phone, lockout, password policy, session timeout, optional TOTP 2FA), branch context & `BelongsToBranch` scoping, roles/permissions, approvals, separation of duties, effective-dated settings, document numbering, audit/deviation ledgers, attachments, and notifications.

## Tables

- `branches` (`id`, `code`, `name`, `is_active`) — seeded with `SHA` (Shashemene) and `KOF` (Kofele) via `BranchSeeder`.
- `users` (extended via additive migration) — `username`, `phone`, `is_active`, `last_login_at`, `employee_id`, `failed_login_attempts`, `locked_until`, `two_factor_secret`, `two_factor_confirmed_at`.
- `branch_user` (`user_id`, `branch_id`, `is_default`).
- `role_assignments` (`user_id`, `role_id`, `branch_id` nullable where `null` = all branches).
- `setting_definitions` (`key`, `group`, `label`, `type`, `default`, `validation_rules`, `is_branch_scoped`) and `settings` (`id`, `key`, `branch_id`, `value`, `effective_from`, `effective_to`, `changed_by`).
- `document_sequences` (`branch_id`, `type`, `prefix`, `next_number`, `padding`) and `document_numbers` (issued number ledger for gap auditing).
- `document_reversals` (append-only linked reversal records with `reason`, `reversed_by`, `approved_by`, `reversed_at`).
- `approval_rules`, `approval_requests`, `approval_steps` (multi-step value-tiered approval engine).
- `document_actions` (append-only ledger linking related documents by `chain_key` for Separation-of-Duties enforcement).
- `audit_logs` (append-only with MySQL/SQLite UPDATE & DELETE triggers), `deviation_logs`, `attachments` (private disk, archivable), and `notifications`.

## Services & Contracts

- `App\Modules\Core\Contracts\BranchContextContract` / `App\Modules\Core\Services\BranchContext` — session-backed active branch and read-only Consolidated mode.
- `App\Modules\Core\Services\AuthService` — username/phone/email sign-in, 5-attempt / 15-minute lockout, `last_login_at`, optional TOTP verification.
- `App\Modules\Core\Services\PasswordPolicy` — minimum 10 chars, mixed case, letters, numbers, symbols.
- `App\Modules\Core\Services\TotpService` — RFC 6238 TOTP secret/code generator & verifier.
- `App\Modules\Core\Contracts\AccessServiceContract` / `App\Modules\Core\Services\AccessService` — branch-aware `can($user, $permission, $branchId)` wired into Laravel `Gate` and Filament resource policies (`ModuleResourcePolicy`, `BranchPolicy`, `UserPolicy`).
- `App\Modules\Core\Services\PermissionRegistry` — `PermissionRegistry::register($module, $resources, $actions)` registry for `module.resource.action` permissions (`view`, `create`, `edit`, `approve`, `post`, `reverse`, `export`, `view_cost`).
- `RolesAndPermissionsSeeder` — seeds all 16 official roles and initial role-to-permission mappings.
- `App\Modules\Core\Contracts\SettingsContract` / `SettingsService` / `Settings::get(key, branchId, date)` & `SettingRegistry::register(...)` — effective-dated settings with branch override over global and validation rules (`SettingsSeeder` seeds 24 baseline settings including tax rates, warehouse KPIs, session timeout, approval limits, and variance tolerances).
- `App\Modules\Core\Contracts\DocumentNumberContract` / `DocumentNumberService` / `DocumentNumber::next(type, branchId)` — transactional row-locked numbering (`SHA-PO-000123`), `DocumentGapDetector`, and `php artisan core:document-gaps`.
- `App\Support\Concerns\PostableDocument` & `App\Modules\Core\Contracts\ReversalApprovalCheckerContract` (`DefaultReversalApprovalChecker`) — `draft`/`posted`/`reversed` lifecycle, model update/delete immutability guard (`ImmutableDocumentException`), permission-gated `reverse(reason, user, approver)`, and post-commit `DocumentPosted` / `DocumentReversed` events.
- `App\Modules\Core\Contracts\ApprovalServiceContract` / `ApprovalService` / `Approvals::request(...)`, `approve(...)`, `reject(...)` — sequential role-based approval workflow with next-approver notifications (`ApprovalStepAssignedNotification`), post-commit `ApprovalRequested` / `ApprovalCompleted` events, and automatic posting gate inside `PostableDocument::post()`.
- `App\Modules\Core\Contracts\SeparationOfDutiesContract` / `SodActions` / `SeparationOfDuties::assert(user, actionKey, chainKey)` (`config/sod.php`) — enforces all 10 Separation-of-Duties rules with zero manager override (`SodViolation`).
- `AuditLoggerContract` / `AuditLogger` & `App\Support\Concerns\Auditable` — automatic create/update/post/reverse audit trail.
- `DeviationServiceContract` / `Deviations::require(...)` — blocks actions until an approved deviation exists.
- `AttachmentService` & `AttachmentUpload` — private-disk uploads with MIME/size checks and GD JPEG thumbnails, plus `POST /api/field/v1/attachments`.
- `NotificationServiceContract` / `NotificationService` & `SmsChannelContract` (`LogSmsChannel`) — database + mail notifications, Filament bell, and `/api/field/v1/notifications`.
- `App\Support\Concerns\Archivable` (archive instead of hard delete) and `App\Support\Concerns\SupportsDowntimeEntry` (`core.downtime.backdate` permission + `DowntimeAuditReport`).
- `App\Modules\Core\Http\Middleware\ApplyBranchAndSessionPolicy` — resolves branch context and enforces idle session timeout from `session_timeout_minutes` setting.

## Filament Screens

- Custom Login page (`App\Modules\Core\Filament\Pages\Auth\Login`) with Username/Phone + optional TOTP code.
- Top-bar branch switcher (`POST /admin/branch-context`) for `Owner` and `General Manager` (including `Consolidated (Read-Only)`).
- `BranchResource` and `UserResource` under `Administration`.
- `ApprovalRuleResource` (`/admin/approval-rules`) under `Administration` to manage value-tiered approval rules.
- `RolePermissionMatrix` page (`/admin/role-permission-matrix`) under `Administration` to view and edit role permissions per module.
- `SettingsPage` (`/admin/settings`) under `Administration` grouped by area with effective-dated editing and change history.
- `DocumentGapReport` (`/admin/document-gap-report`) under `Reports` listing missing sequence numbers per branch and document type.
- `AuditLogResource` (`/admin/audit-logs`, read-only with filters & CSV export), `DeviationLogResource` (`/admin/deviation-logs`), and `DowntimeAuditReport` (`/admin/downtime-audit-report`).

## Cross-Module Communication

Other modules interact with `Core` only through `Contracts/`, `DTOs/`, and `Events/`.
