#!/usr/bin/env bash
# Restore drill: load the newest backup into a scratch database and compare it with the live one.
#   bin/verify-backup.sh [scratch_db]   (default: <DB_NAME>_verify; it must already exist and be writable by DB_USER)
# Exit 0 = the backup restores and every live table exists in it (row-count drift since the backup is reported, not fatal).
# Non-zero = restore failed or tables are missing. Run monthly and before go-live.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
set -a; source <(grep -E '^(DB_HOST|DB_PORT|DB_NAME|DB_USER|DB_PASS)=' "$ROOT/.env"); set +a
SCRATCH="${1:-${DB_NAME}_verify}"
[[ "$SCRATCH" != "$DB_NAME" ]] || { echo "Refusing to verify into the live database." >&2; exit 1; }
DEST="${BACKUP_DIR:-$ROOT/storage/backups}"
FILE="$(ls -t "$DEST"/${DB_NAME}-*.sql.gz 2>/dev/null | head -1 || true)"
[[ -n "$FILE" ]] || { echo "No backup found in $DEST" >&2; exit 1; }
CLIENT="$(command -v mariadb || command -v mysql)"
export MYSQL_PWD="$DB_PASS"
q() { "$CLIENT" -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "$DB_USER" -N -B "$@" 2> >(grep -v "ssl-verify-server-cert" >&2); }
echo "Verifying $(basename "$FILE") into $SCRATCH"
drops="$(q -e "SELECT CONCAT('DROP TABLE IF EXISTS \`',table_name,'\`;') FROM information_schema.tables WHERE table_schema='$SCRATCH'" | tr '\n' ' ')"
q "$SCRATCH" -e "SET FOREIGN_KEY_CHECKS=0; $drops SET FOREIGN_KEY_CHECKS=1;"
gzip -dc "$FILE" | q "$SCRATCH"
bad=0
while read -r t; do
  live=$(q "$DB_NAME" -e "SELECT COUNT(*) FROM \`$t\`")
  rest=$(q "$SCRATCH" -e "SELECT COUNT(*) FROM \`$t\`" 2>/dev/null || echo MISSING)
  if [[ "$rest" == MISSING ]]; then echo "  MISSING table $t"; bad=1
  elif [[ "$live" != "$rest" ]]; then echo "  $t: live=$live backup=$rest (changed since the backup was taken)"
  fi
done < <(q -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$DB_NAME' AND table_type='BASE TABLE' ORDER BY 1")
tables=$(q -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$SCRATCH'")
if [[ $bad -eq 0 ]]; then echo "OK: backup restored cleanly ($tables tables)."; else echo "FAILED: backup is incomplete." >&2; exit 2; fi
