#!/usr/bin/env bash
# Cut-over database snapshot & rollback helper for Haji Buno OCCD ERP.
# Usage:
#   ./scripts/cutover-rollback.sh snapshot <output.sql>
#   ./scripts/cutover-rollback.sh restore  <snapshot.sql>

set -euo pipefail

ACTION="${1:-}"
FILE="${2:-}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-hboccd}"
DB_USERNAME="${DB_USERNAME:-hboccd}"
DB_PASSWORD="${DB_PASSWORD:-secret}"

if [[ -z "$ACTION" || -z "$FILE" ]]; then
  echo "Usage: $0 {snapshot|restore} <file.sql>" >&2
  exit 1
fi

if [[ "$ACTION" == "snapshot" ]]; then
  mysqldump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" --single-transaction --routines --triggers "$DB_DATABASE" > "$FILE"
  echo "Snapshot saved to $FILE"
elif [[ "$ACTION" == "restore" ]]; then
  mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" < "$FILE"
  echo "Database $DB_DATABASE restored from $FILE"
else
  echo "Unknown action: $ACTION" >&2
  exit 1
fi
