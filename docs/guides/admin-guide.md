# Administrator Guide — Haji Buno OCCD ERP

- **Branches & Users**: Manage branches (`SHA`, `KOF`, `TRN`), assign role-scoped permissions per branch, and enforce separation of duties (never assign conflicting maker/checker roles to one user).
- **Effective-Dated Settings**: Update tax rates, tolerances, approval thresholds, and expiry policies via Settings with future/current effective dates (never hard-code).
- **Scheduled Jobs & Maintenance**:
  - `php artisan ledger:verify` — verify stock balances against append-only `stock_ledger`
  - `php artisan reports:deliver-scheduled` — deliver daily/weekly/monthly email reports
  - `php artisan erp:cutover:check {branch}` — verify go-live gates
- **Backups & Rollback**: Use `scripts/cutover-rollback.sh snapshot <file.sql>` before major cut-overs and `restore <file.sql>` if rollback is required.
