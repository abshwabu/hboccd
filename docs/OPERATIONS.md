# Haji Buno OCCD ERP — Operations, Backup & Monitoring Guide

## 1. Backups & Recovery (RTO: 4 Hours)

- **Nightly Encrypted Backup (`scripts/backup-nightly.sh`)**:
  - Runs nightly at `01:30 Africa/Addis_Ababa` via system cron.
  - Produces a `mysqldump --single-transaction --routines --triggers` compressed with `gzip -9` and encrypted at rest using OpenSSL `AES-256-CBC` (`PBKDF2`).
  - Syncs encrypted DB backups and `storage/app/private` attachments to an off-server S3-compatible / `rclone` target (`BACKUP_REMOTE`).
  - **Retention**: 30 daily backups + 12 monthly backups (1st of each month).
- **Quarterly Restore Drill (`scripts/restore-drill.sh`)**:
  - Decrypts and restores the latest encrypted backup into a staging database (`hboccd_drill`).
  - Runs the verification query set:
    1. `php artisan ledger:verify` (stock balances == append-only `stock_ledger`).
    2. SQL Trial Balance check (`SUM(debit) - SUM(credit) = 0.00`).
  - **Recovery Time Objective (RTO)**: **4 hours** maximum from incident declaration to verified service restoration.

## 2. Queue Workers & Scheduler

- **Supervisor**: Install `deploy/supervisor/hboccd-worker.conf` (4 workers, `tries=3`, `timeout=120`).
- **Scheduler Cron**: `* * * * * cd /var/www/hboccd && php artisan schedule:run >> /dev/null 2>&1`
- **Scheduled Jobs (`php artisan schedule:list`)**:
  - `queue:prune-batches` (daily), `sanctum:prune-expired` (daily), `model:prune` (daily)
  - `NotifyExpiringClaimsJob` (daily 08:00), `NotifyOverdueGrnsJob` (hourly), `NotifyDueInvestigationsJob` (hourly), `NotifyUncollectedOrdersJob` (hourly)
  - `RunScheduledCountPlannerJob` (daily spot 06:00, weekly section Mon 06:15)
  - `MoveExpiredStockToHoldJob` (daily 00:30), `CheckMissingHousekeepingJob` (daily 18:00)
  - `RunWarehouseAlertsAndKpisJob` (near-expiry weekly Mon 07:00, monthly levels 1st 07:30, monthly KPIs 1st 08:00)
  - `RunWeeklyEmptiesReconciliationJob` (weekly Mon 06:30)
  - `reports:deliver-scheduled` (hourly), `ledger:verify` (daily 02:00)

## 3. Monitoring & Alerting

- **Health Endpoints**:
  - `GET /up` — Laravel lightweight liveness probe.
  - `GET /api/health` — Checks database connectivity, free disk space (`> 100 MB`), and `failed_jobs_count` (returns `200` when `ok`, `503` when `degraded`).
- **Error Tracking & Failed-Job Alerts**: `AppServiceProvider` registers `Queue::failing(...)` logging structured `CRITICAL` alerts (wire to Sentry/Flare/Slack webhook via `LOG_STACK`).
- **Uptime Checks**: Configure an external monitor (e.g. UptimeRobot / Better Stack) to poll `GET /api/health` every 60 seconds and alert on `503` or `failed_jobs_count > 0` or `disk_free_mb < 1024`.
