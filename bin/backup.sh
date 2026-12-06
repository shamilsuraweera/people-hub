#!/usr/bin/env bash
# Nightly database backup. Cron: 30 1 * * * /path/to/people-hub/bin/backup.sh
# Credentials come from .env and are passed via MYSQL_PWD (never on the command line).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
set -a; source <(grep -E '^(DB_HOST|DB_PORT|DB_NAME|DB_USER|DB_PASS|BACKUP_COPY_TO)=' "$ROOT/.env"); set +a
DEST="${BACKUP_DIR:-$ROOT/storage/backups}"
KEEP_DAYS="${BACKUP_RETENTION_DAYS:-14}"
DUMP="$(command -v mariadb-dump || command -v mysqldump)"
mkdir -p "$DEST"
FILE="$DEST/${DB_NAME}-$(date +%Y%m%d-%H%M%S).sql.gz"
export MYSQL_PWD="$DB_PASS"
"$DUMP" -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "$DB_USER" \
  --single-transaction --routines --triggers --default-character-set=utf8mb4 "$DB_NAME" | gzip -9 > "$FILE.partial"
gzip -t "$FILE.partial"          # refuse to keep a corrupt archive
mv "$FILE.partial" "$FILE"
chmod 600 "$FILE"
find "$DEST" -name "${DB_NAME}-*.sql.gz" -mtime +"$KEEP_DAYS" -delete
# Optional off-box copy (mounted share, synced folder): BACKUP_COPY_TO=/mnt/offsite/peoplehub
if [[ -n "${BACKUP_COPY_TO:-}" ]]; then
  mkdir -p "$BACKUP_COPY_TO" && cp -p "$FILE" "$BACKUP_COPY_TO/" || { echo "OFFSITE COPY FAILED to $BACKUP_COPY_TO" >&2; exit 3; }
  find "$BACKUP_COPY_TO" -name "${DB_NAME}-*.sql.gz" -mtime +"$KEEP_DAYS" -delete
  echo "Copied to $BACKUP_COPY_TO"
fi
echo "Backup written: $FILE ($(du -h "$FILE" | cut -f1))"
