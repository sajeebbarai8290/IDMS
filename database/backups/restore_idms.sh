#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 2 ]]; then
  echo "Usage: $0 <backup_file.dump> <target_database> [--recreate] [--confirm-production]" >&2
  exit 1
fi

BACKUP_FILE="$1"
TARGET_DB="$2"
shift 2

RECREATE=false
CONFIRM_PROD=false
for arg in "$@"; do
  case "$arg" in
    --recreate) RECREATE=true ;;
    --confirm-production) CONFIRM_PROD=true ;;
  esac
done

DB_HOST="${IDMS_DB_HOST:-127.0.0.1}"
DB_PORT="${IDMS_DB_PORT:-5432}"
DB_USER="${IDMS_DB_USER:-idms_user}"

if [[ -z "${PGPASSWORD:-}" ]]; then
  echo "ERROR: PGPASSWORD must be set in the environment." >&2
  exit 1
fi

if [[ ! -f "$BACKUP_FILE" ]]; then
  echo "ERROR: Backup file not found: $BACKUP_FILE" >&2
  exit 1
fi

if [[ ! "$TARGET_DB" =~ ^[a-zA-Z0-9_]+$ ]]; then
  echo "ERROR: Invalid database identifier: $TARGET_DB" >&2
  exit 1
fi

if [[ ("$TARGET_DB" == "idms_db" || "$TARGET_DB" == "${IDMS_DB_NAME:-}") && "$CONFIRM_PROD" != "true" ]]; then
  echo "ERROR: Refusing to overwrite live database '$TARGET_DB' without --confirm-production." >&2
  exit 1
fi

SHA_FILE="${BACKUP_FILE}.sha256"
if [[ ! -f "$SHA_FILE" ]]; then
  echo "ERROR: Missing checksum file: $SHA_FILE" >&2
  exit 1
fi

EXPECTED_SHA="$(awk '{print $1}' "$SHA_FILE")"
ACTUAL_SHA="$(sha256sum "$BACKUP_FILE" | awk '{print $1}')"
if [[ "$EXPECTED_SHA" != "$ACTUAL_SHA" ]]; then
  echo "ERROR: SHA-256 mismatch! expected=$EXPECTED_SHA actual=$ACTUAL_SHA" >&2
  exit 1
fi
echo "[IDMS BCDR] Checksum verified (sha256=${ACTUAL_SHA})."

if [[ "$RECREATE" == "true" ]]; then
  psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d postgres -v ON_ERROR_STOP=1 -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '${TARGET_DB}' AND pid <> pg_backend_pid();" >/dev/null
  psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d postgres -v ON_ERROR_STOP=1 -c "DROP DATABASE IF EXISTS \"${TARGET_DB}\";"
  psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d postgres -v ON_ERROR_STOP=1 -c "CREATE DATABASE \"${TARGET_DB}\";"
else
  EXISTS="$(psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d postgres -t -A -c "SELECT 1 FROM pg_database WHERE datname = '${TARGET_DB}';")"
  if [[ "$EXISTS" != "1" ]]; then
    psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d postgres -v ON_ERROR_STOP=1 -c "CREATE DATABASE \"${TARGET_DB}\";"
  fi
fi

psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$TARGET_DB" -v ON_ERROR_STOP=1 -c "CREATE EXTENSION IF NOT EXISTS postgis;"
pg_restore -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$TARGET_DB" --clean --if-exists --no-owner --no-privileges --exit-on-error "$BACKUP_FILE"

echo "[IDMS BCDR] Restore to '${TARGET_DB}' completed cleanly."
