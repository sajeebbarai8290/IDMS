# IDMS PostgreSQL Backup, Restore, and BCDR Verification Scripts

These scripts implement automated PostgreSQL + PostGIS backup, SHA-256 verification, isolated test restoration, and controlled disaster recovery drills for IDMS without touching live production data during routine verification.

## Scripts

- `backup_idms.ps1` / `backup_idms.sh`: Creates compressed `pg_dump` custom-format archives (`-Fc`), generates `.sha256` sidecar checksums and `.manifest.json` metadata, and enforces retention cleanup.
- `restore_idms.ps1` / `restore_idms.sh`: Validates the `.sha256` checksum before restoring via `pg_restore`. Requires explicit confirmation if targeting the live `idms_db` database.
- `verify_backup_restore.ps1` / `verify_backup_restore.sh`: Restores a backup into an isolated ephemeral database (`idms_bcdr_verify_*`), asserts all 15 schemas, PostGIS availability, key table row counts, and audit immutability triggers, emits a JSON verification report, and drops the ephemeral verification database afterward.

## Usage (PowerShell / Windows)

```powershell
# 1. Create verified backup
.\database\backups\backup_idms.ps1 -Database idms_db -Port 5433 -Username idms_user

# 2. Run non-destructive BCDR restore verification drill on an isolated database
.\database\backups\verify_backup_restore.ps1 -BackupFile .\database\backups\archives\idms_db_latest.dump -Port 5433 -Username idms_user
```

## Usage (Linux / Cron)

```bash
# Daily encrypted/checksummed backup at 02:00 Asia/Dhaka
0 2 * * * IDMS_DB_NAME=idms_db IDMS_DB_PORT=5432 /var/www/idms/database/backups/backup_idms.sh >> /var/log/idms-backup.log 2>&1

# Weekly automated BCDR restore verification drill
0 4 * * 0 IDMS_DB_PORT=5432 /var/www/idms/database/backups/verify_backup_restore.sh /var/backups/idms/idms_db_latest.dump >> /var/log/idms-bcdr-verify.log 2>&1
```
