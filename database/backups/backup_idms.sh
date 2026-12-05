#!/usr/bin/env bash
set -euo pipefail

DB_HOST="${IDMS_DB_HOST:-127.0.0.1}"
DB_PORT="${IDMS_DB_PORT:-5432}"
DB_NAME="${IDMS_DB_NAME:-idms_db}"
DB_USER="${IDMS_DB_USER:-idms_user}"
BACKUP_DIR="${IDMS_BACKUP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/archives}"
RETENTION_DAYS="${IDMS_RETENTION_DAYS:-30}"
OFFSITE_DIR="${IDMS_OFFSITE_DIR:-}"

if [[ -z "${PGPASSWORD:-}" ]]; then
  echo "ERROR: PGPASSWORD must be set in the environment." >&2
  exit 1
fi

mkdir -p "$BACKUP_DIR"

TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
BASE_NAME="${DB_NAME}_${TIMESTAMP}"
DUMP_PATH="${BACKUP_DIR}/${BASE_NAME}.dump"
SHA_PATH="${DUMP_PATH}.sha256"
MANIFEST_PATH="${BACKUP_DIR}/${BASE_NAME}.manifest.json"
LATEST_LINK="${BACKUP_DIR}/${DB_NAME}_latest.dump"

echo "[IDMS BCDR] Creating compressed pg_dump archive for ${DB_NAME} (${DB_HOST}:${DB_PORT})..."
pg_dump -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" -Fc -Z 9 --no-owner --no-privileges -f "$DUMP_PATH"

sha256sum "$DUMP_PATH" > "$SHA_PATH"
SHA256_VAL="$(awk '{print $1}' "$SHA_PATH")"
SIZE_BYTES="$(wc -c < "$DUMP_PATH" | tr -d ' ')"
PG_VER="$(psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" -t -A -c 'SELECT version();' | head -n 1)"

cat > "$MANIFEST_PATH" <<EOF
{
  "database": "${DB_NAME}",
  "host": "${DB_HOST}",
  "port": ${DB_PORT},
  "created_at": "$(date -Iseconds)",
  "archive_file": "${BASE_NAME}.dump",
  "sha256": "${SHA256_VAL}",
  "size_bytes": ${SIZE_BYTES},
  "postgres_version": "${PG_VER//\"/\\\"}",
  "format": "pg_dump_custom_compressed"
}
EOF

cp -f "$DUMP_PATH" "$LATEST_LINK"
echo "${SHA256_VAL}  $(basename "$LATEST_LINK")" > "${LATEST_LINK}.sha256"

if [[ -n "$OFFSITE_DIR" ]]; then
  mkdir -p "$OFFSITE_DIR"
  cp -f "$DUMP_PATH" "$SHA_PATH" "$MANIFEST_PATH" "$OFFSITE_DIR/"
fi

if [[ "$RETENTION_DAYS" -gt 0 ]]; then
  find "$BACKUP_DIR" -maxdepth 1 -type f -name "${DB_NAME}_*.dump" ! -name "${DB_NAME}_latest.dump" -mtime "+${RETENTION_DAYS}" -delete
fi

echo "[IDMS BCDR] Backup succeeded: ${DUMP_PATH} (${SIZE_BYTES} bytes, sha256=${SHA256_VAL})"
