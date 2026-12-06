#!/usr/bin/env bash
# Restore a backup into a database:  bin/restore.sh <backup.sql.gz> [target_db] [--yes]
# Defaults to the DB in .env. Restoring over a live database REPLACES its tables.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FILE="${1:?usage: restore.sh <backup.sql.gz> [target_db] [--yes]}"
set -a; source <(grep -E '^(DB_HOST|DB_PORT|DB_NAME|DB_USER|DB_PASS)=' "$ROOT/.env"); set +a
TARGET="${2:-$DB_NAME}"
if [[ "${3:-}" != "--yes" ]]; then
  read -r -p "This will overwrite tables in '$TARGET'. Type the database name to continue: " ans
  [[ "$ans" == "$TARGET" ]] || { echo "Aborted."; exit 1; }
fi
CLIENT="$(command -v mariadb || command -v mysql)"
export MYSQL_PWD="$DB_PASS"
gzip -dc "$FILE" | "$CLIENT" -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "$DB_USER" "$TARGET"
echo "Restored $FILE into $TARGET."
