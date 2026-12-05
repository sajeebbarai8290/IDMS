param(
    [Parameter(Mandatory = $true)]
    [string]$BackupFile,
    [Parameter(Mandatory = $true)]
    [string]$TargetDatabase,
    [string]$DbHost = $(if ($env:IDMS_DB_HOST) { $env:IDMS_DB_HOST } else { '127.0.0.1' }),
    [int]$Port = $(if ($env:IDMS_DB_PORT) { [int]$env:IDMS_DB_PORT } else { 5433 }),
    [string]$Username = $(if ($env:IDMS_DB_USER) { $env:IDMS_DB_USER } else { 'idms_user' }),
    [string]$Password = $env:PGPASSWORD,
    [string]$PgContainer = $env:IDMS_PG_CONTAINER,
    [switch]$RecreateDatabase,
    [switch]$ConfirmProductionRestore
)

$ErrorActionPreference = 'Stop'

if ([string]::IsNullOrWhiteSpace($Password)) {
    throw 'PGPASSWORD environment variable or -Password parameter is required.'
}

if (-not (Test-Path $BackupFile)) {
    throw "Backup file not found: $BackupFile"
}

if (($TargetDatabase -eq 'idms_db' -or $TargetDatabase -eq $env:IDMS_DB_NAME) -and -not $ConfirmProductionRestore) {
    throw "Refusing to overwrite live database '$TargetDatabase' without -ConfirmProductionRestore switch."
}

$shaPath = "${BackupFile}.sha256"
if (-not (Test-Path $shaPath)) {
    throw "Missing SHA-256 verification file: $shaPath"
}

$expectedSha = ((Get-Content -Path $shaPath -TotalCount 1).Trim() -split '\s+')[0].ToLowerInvariant()
$actualSha = (Get-FileHash -Path $BackupFile -Algorithm SHA256).Hash.ToLowerInvariant()
if ($expectedSha -ne $actualSha) {
    throw "SHA-256 checksum mismatch for '$BackupFile'. Expected=$expectedSha Actual=$actualSha"
}
Write-Host "[IDMS BCDR] Checksum verified (sha256=$actualSha)."

$pgRestoreCmd = Get-Command pg_restore -ErrorAction SilentlyContinue
$psqlCmd = Get-Command psql -ErrorAction SilentlyContinue

function Invoke-Psql([string]$Db, [string]$Sql) {
    if ($psqlCmd) {
        & $psqlCmd.Source -h $DbHost -p $Port -U $Username -d $Db -v ON_ERROR_STOP=1 -t -A -c $Sql
        if ($LASTEXITCODE -ne 0) {
            throw "psql failed on '$Db' with exit code $LASTEXITCODE"
        }
    } else {
        $dockerCmd = Get-Command docker -ErrorAction Stop
        & $dockerCmd.Source exec -e "PGPASSWORD=$Password" $script:ResolvedContainer psql -U $Username -d $Db -v ON_ERROR_STOP=1 -t -A -c $Sql
        if ($LASTEXITCODE -ne 0) {
            throw "docker exec psql failed on '$Db' with exit code $LASTEXITCODE"
        }
    }
}

$hadEnvPw = -not [string]::IsNullOrWhiteSpace($env:PGPASSWORD)
$env:PGPASSWORD = $Password
try {
    if (-not ($pgRestoreCmd -and $psqlCmd)) {
        $dockerCmd = Get-Command docker -ErrorAction SilentlyContinue
        if (-not $dockerCmd) {
            throw 'Neither native PostgreSQL client tools nor docker CLI were found.'
        }
        if ([string]::IsNullOrWhiteSpace($PgContainer)) {
            $PgContainer = (& $dockerCmd.Source ps --filter 'ancestor=postgis/postgis' --format '{{.Names}}' | Select-Object -First 1)
            if ([string]::IsNullOrWhiteSpace($PgContainer)) {
                $PgContainer = (& $dockerCmd.Source ps --format '{{.Names}}' | Where-Object { $_ -match 'postgres|postgis' } | Select-Object -First 1)
            }
        }
        if ([string]::IsNullOrWhiteSpace($PgContainer)) {
            throw 'Could not locate a running PostgreSQL/PostGIS container.'
        }
        $script:ResolvedContainer = $PgContainer
    }

    if (-not ($TargetDatabase -match '^[a-zA-Z0-9_]+$')) {
        throw "Invalid target database identifier: $TargetDatabase"
    }

    if ($RecreateDatabase) {
        Write-Host "[IDMS BCDR] Recreating target database '$TargetDatabase'..."
        Invoke-Psql 'postgres' "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '$TargetDatabase' AND pid <> pg_backend_pid();" | Out-Null
        Invoke-Psql 'postgres' "DROP DATABASE IF EXISTS `"$TargetDatabase`";" | Out-Null
        Invoke-Psql 'postgres' "CREATE DATABASE `"$TargetDatabase`";" | Out-Null
    } else {
        $exists = Invoke-Psql 'postgres' "SELECT 1 FROM pg_database WHERE datname = '$TargetDatabase';"
        if (($exists -as [string]).Trim() -ne '1') {
            Invoke-Psql 'postgres' "CREATE DATABASE `"$TargetDatabase`";" | Out-Null
        }
    }

    # Ensure PostGIS extension exists prior to restoring spatial schemas/columns
    Invoke-Psql $TargetDatabase 'CREATE EXTENSION IF NOT EXISTS postgis;' | Out-Null

    if ($pgRestoreCmd -and $psqlCmd) {
        Write-Host "[IDMS BCDR] Restoring archive into '$TargetDatabase' via native pg_restore..."
        & $pgRestoreCmd.Source -h $DbHost -p $Port -U $Username -d $TargetDatabase --clean --if-exists --no-owner --no-privileges --exit-on-error $BackupFile
        if ($LASTEXITCODE -ne 0) {
            throw "pg_restore exited with code $LASTEXITCODE"
        }
    } else {
        $dockerCmd = Get-Command docker -ErrorAction Stop
        $leaf = Split-Path $BackupFile -Leaf
        $containerTmp = "/tmp/restore_${TargetDatabase}_${leaf}"
        Write-Host "[IDMS BCDR] Restoring archive into '$TargetDatabase' inside container '$($script:ResolvedContainer)'..."
        & $dockerCmd.Source cp $BackupFile "$($script:ResolvedContainer):${containerTmp}"
        if ($LASTEXITCODE -ne 0) {
            throw "docker cp to container failed with exit code $LASTEXITCODE"
        }
        try {
            & $dockerCmd.Source exec -e "PGPASSWORD=$Password" $script:ResolvedContainer pg_restore -U $Username -d $TargetDatabase --clean --if-exists --no-owner --no-privileges --exit-on-error $containerTmp
            if ($LASTEXITCODE -ne 0) {
                throw "docker exec pg_restore failed with exit code $LASTEXITCODE"
            }
        } finally {
            & $dockerCmd.Source exec $script:ResolvedContainer rm -f $containerTmp | Out-Null
        }
    }

    Write-Host "[IDMS BCDR] Restore to '$TargetDatabase' completed cleanly."
} finally {
    if (-not $hadEnvPw) {
        Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue
    }
}
