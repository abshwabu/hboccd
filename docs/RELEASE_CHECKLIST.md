# Haji Buno OCCD ERP — Release Checklist (`v1.0.0`)

## 1. Pre-Release & Packaging
- [ ] All automated checks pass: `composer lint`, `composer analyse` (0 errors), `composer test` (all suites including `tests/Acceptance/SrsAcceptanceSuiteTest.php`).
- [ ] Dependency audit clean: `composer audit` and `npm audit`.
- [ ] Update `CHANGELOG.md` and create annotated Git tag: `git tag -a v1.0.0 -m "Release v1.0.0"`.

## 2. Production Environment Review
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Africa/Addis_Ababa`.
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, HTTPS enforced with HSTS.
- [ ] `BACKUP_ENCRYPTION_KEY` and `BACKUP_REMOTE` configured for `scripts/backup-nightly.sh`.
- [ ] Supervisor worker config (`deploy/supervisor/hboccd-worker.conf`) installed and running.
- [ ] Cron running `php artisan schedule:run` every minute and `scripts/backup-nightly.sh` at `01:30`.

## 3. Database Dry-Run & Seed
- [ ] Take pre-release snapshot: `./scripts/cutover-rollback.sh snapshot /backups/pre_release_v1.0.0.sql`.
- [ ] Dry-run migrations on a copy of production data: `php artisan migrate --pretend`.
- [ ] Run migrations and seed idempotent defaults (roles, permissions, settings, sequences, excise classes, checklists):
  ```bash
  php artisan migrate --force
  php artisan db:seed --force
  php artisan filament:assets
  php artisan optimize
  ```

## 4. Rollback Instructions
1. Put app in maintenance mode: `php artisan down`.
2. Restore pre-release snapshot: `./scripts/cutover-rollback.sh restore /backups/pre_release_v1.0.0.sql`.
3. Check out previous release tag, run `php artisan optimize:clear`, restart Supervisor workers, and bring app up: `php artisan up`.

## 5. Post-Release Smoke Test List
- [ ] `GET /api/health` returns `200` (`status: ok`, `database: ok`, `failed_jobs_count: 0`).
- [ ] `GET /` redirects to `/admin/login` with Filament CSS loaded.
- [ ] Log in as Owner/GM; verify `/admin/owner-dashboard` and `/admin/reports` load cleanly.
- [ ] Verify `/field` PWA loads and `/api/field/v1/sync` returns `401` unauthenticated.
- [ ] Run `php artisan ledger:verify` and `php artisan schedule:list` — both exit `0`.
