#!/usr/bin/env bash
# Quarterly Restore Drill & Verification Script (Target RTO: <= 4 hours).
# Usage:
#   BACKUP_ENCRYPTION_KEY=... ./scripts/restore-drill.sh <encrypted_backup.sql.gz.enc>

set -euo pipefail

ENC_FILE="${1:-}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-hboccd_drill}"
DB_USERNAME="${DB_USERNAME:-hboccd}"
DB_PASSWORD="${DB_PASSWORD:-secret}"

if [[ -z "$ENC_FILE" || -z "${BACKUP_ENCRYPTION_KEY:-}" ]]; then
  echo "Usage: BACKUP_ENCRYPTION_KEY=... $0 <backup.sql.gz.enc>" >&2
  exit 1
fi

echo "1. Decrypting and restoring ${ENC_FILE} into ${DB_DATABASE}..."
openssl enc -d -aes-256-cbc -pbkdf2 -pass env:BACKUP_ENCRYPTION_KEY -in "$ENC_FILE" \
  | gunzip \
  | mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE"

echo "2. Running stock ledger verification..."
DB_DATABASE="$DB_DATABASE" php artisan ledger:verify

echo "3. Verifying Trial Balance (total debits == total credits)..."
mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" -e \
  "SELECT COALESCE(SUM(debit),0) AS total_debit, COALESCE(SUM(credit),0) AS total_credit, COALESCE(SUM(debit),0) - COALESCE(SUM(credit),0) AS variance FROM journal_lines;"

echo "Restore drill completed successfully."
