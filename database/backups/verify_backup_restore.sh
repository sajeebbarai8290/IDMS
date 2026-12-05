#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 ]]; then
  echo "Usage: $0 <backup_file.dump>" >&2
  exit 1
fi

BACKUP_FILE="$1"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DB_HOST="${IDMS_DB_HOST:-127.0.0.1}"
DB_PORT="${IDMS_DB_PORT:-5432}"
DB_USER="${IDMS_DB_USER:-idms_user}"
VERIFY_DB="idms_bcdr_verify_$(date +%Y%m%d_%H%M%S)"

if [[ -z "${PGPASSWORD:-}" ]]; then
  echo "ERROR: PGPASSWORD must be set in the environment." >&2
  exit 1
fi

cleanup() {
  psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d postgres -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '${VERIFY_DB}' AND pid <> pg_backend_pid();" >/dev/null 2>&1 || true
  psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d postgres -c "DROP DATABASE IF EXISTS \"${VERIFY_DB}\";" >/dev/null 2>&1 || true
}
trap cleanup EXIT

bash "${SCRIPT_DIR}/restore_idms.sh" "$BACKUP_FILE" "$VERIFY_DB" --recreate

EXPECTED_SCHEMAS=(core beneficiary disaster damage logistics distribution project volunteer workflow notification document audit gis analytics ai)
PRESENT_SCHEMAS="$(psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$VERIFY_DB" -t -A -c "SELECT schema_name FROM information_schema.schemata;")"

for schema in "${EXPECTED_SCHEMAS[@]}"; do
  if ! grep -qx "$schema" <<< "$PRESENT_SCHEMAS"; then
    echo "ERROR: Missing expected schema '${schema}' after restore!" >&2
    exit 1
  fi
done

POSTGIS_VER="$(psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$VERIFY_DB" -t -A -c "SELECT PostGIS_Lib_Version();")"
UNITS_COUNT="$(psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$VERIFY_DB" -t -A -c "SELECT COUNT(*) FROM core.administrative_units;")"
AUDIT_COUNT="$(psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$VERIFY_DB" -t -A -c "SELECT COUNT(*) FROM audit.audit_logs;")"
TRIGGER_COUNT="$(psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$VERIFY_DB" -t -A -c "SELECT COUNT(*) FROM pg_trigger WHERE tgname = 'trg_prevent_audit_log_mutation';")"

if [[ "$TRIGGER_COUNT" -lt 1 ]]; then
  echo "ERROR: Audit append-only trigger trg_prevent_audit_log_mutation missing after restore!" >&2
  exit 1
fi

echo "[IDMS BCDR] Verification PASSED on '${VERIFY_DB}' (PostGIS=${POSTGIS_VER}, units=${UNITS_COUNT}, audit_logs=${AUDIT_COUNT})."
