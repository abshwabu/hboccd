# Core Module

## Responsibility

Owns the access and control backbone for Haji Buno OCCD ERP: branches, extended users, authentication (username/phone, lockout, password policy, session timeout, optional TOTP 2FA), branch context & `BelongsToBranch` scoping, roles/permissions, approvals, separation of duties, effective-dated settings, document numbering, audit/deviation ledgers, attachments, and notifications.

## Tables

- `branches` (`id`, `code`, `name`, `is_active`) — seeded with `SHA` (Shashemene) and `KOF` (Kofele) via `BranchSeeder`.
- `users` (extended via additive migration) — `username`, `phone`, `is_active`, `last_login_at`, `employee_id`, `failed_login_attempts`, `locked_until`, `two_factor_secret`, `two_factor_confirmed_at`.
- `branch_user` (`user_id`, `branch_id`, `is_default`).

## Services & Contracts

- `App\Modules\Core\Contracts\BranchContextContract` / `App\Modules\Core\Services\BranchContext` — session-backed active branch and read-only Consolidated mode.
- `App\Modules\Core\Services\AuthService` — username/phone/email sign-in, 5-attempt / 15-minute lockout, `last_login_at`, optional TOTP verification.
- `App\Modules\Core\Services\PasswordPolicy` — minimum 10 chars, mixed case, letters, numbers, symbols.
- `App\Modules\Core\Services\TotpService` — RFC 6238 TOTP secret/code generator & verifier.
- `App\Modules\Core\Http\Middleware\ApplyBranchAndSessionPolicy` — resolves branch context and enforces idle session timeout (`config/core.php`).

## Filament Screens

- Custom Login page (`App\Modules\Core\Filament\Pages\Auth\Login`) with Username/Phone + optional TOTP code.
- Top-bar branch switcher (`POST /admin/branch-context`) for `Owner` and `General Manager` (including `Consolidated (Read-Only)`).
- `BranchResource` and `UserResource` under `Administration`.

## Cross-Module Communication

Other modules interact with `Core` only through `Contracts/`, `DTOs/`, and `Events/`.
