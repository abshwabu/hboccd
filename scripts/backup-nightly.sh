#!/usr/bin/env bash
# Nightly encrypted MySQL dump + private files sync for Haji Buno OCCD ERP.
# Retention: 30 daily + 12 monthly backups, encrypted at rest with AES-256-CBC.
#
# Required env:
#   BACKUP_ENCRYPTION_KEY  (strong passphrase for openssl aes-256-cbc)
# Optional env:
#   BACKUP_DIR=/var/backups/hboccd
#   BACKUP_REMOTE=s3:hboccd-backups   (rclone remote or S3-compatible target)
#   PRIVATE_STORAGE=/var/www/hboccd/storage/app/private

set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/hboccd}"
BACKUP_REMOTE="${BACKUP_REMOTE:-}"
PRIVATE_STORAGE="${PRIVATE_STORAGE:-/var/www/hboccd/storage/app/private}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-hboccd}"
DB_USERNAME="${DB_USERNAME:-hboccd}"
DB_PASSWORD="${DB_PASSWORD:-secret}"

if [[ -z "${BACKUP_ENCRYPTION_KEY:-}" ]]; then
  echo "BACKUP_ENCRYPTION_KEY must be set for encryption at rest." >&2
  exit 1
fi

DATE_TAG="$(date +%Y-%m-%d)"
DAY_OF_MONTH="$(date +%d)"
mkdir -p "${BACKUP_DIR}/daily" "${BACKUP_DIR}/monthly"

DUMP_FILE="${BACKUP_DIR}/daily/hboccd_${DATE_TAG}.sql.gz.enc"

mysqldump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" \
  --single-transaction --routines --triggers "$DB_DATABASE" \
  | gzip -9 \
  | openssl enc -aes-256-cbc -pbkdf2 -salt -pass env:BACKUP_ENCRYPTION_KEY -out "$DUMP_FILE"

if [[ "$DAY_OF_MONTH" == "01" ]]; then
  cp "$DUMP_FILE" "${BACKUP_DIR}/monthly/hboccd_${DATE_TAG}.sql.gz.enc"
fi

# Retention: 30 daily, 12 monthly
find "${BACKUP_DIR}/daily" -type f -name '*.enc' -mtime +30 -delete
find "${BACKUP_DIR}/monthly" -type f -name '*.enc' -mtime +365 -delete

# Off-server sync (rclone / S3-compatible)
if [[ -n "$BACKUP_REMOTE" ]]; then
  rclone sync "${BACKUP_DIR}" "${BACKUP_REMOTE}/db"
  if [[ -d "$PRIVATE_STORAGE" ]]; then
    rclone sync "$PRIVATE_STORAGE" "${BACKUP_REMOTE}/private-files"
  fi
fi

echo "Nightly encrypted backup completed: ${DUMP_FILE}"
