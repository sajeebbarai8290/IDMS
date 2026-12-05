param(
    [Parameter(Mandatory = $true)]
    [string]$BackupFile,
    [string]$DbHost = $(if ($env:IDMS_DB_HOST) { $env:IDMS_DB_HOST } else { '127.0.0.1' }),
    [int]$Port = $(if ($env:IDMS_DB_PORT) { [int]$env:IDMS_DB_PORT } else { 5433 }),
    [string]$Username = $(if ($env:IDMS_DB_USER) { $env:IDMS_DB_USER } else { 'idms_user' }),
    [string]$Password = $env:PGPASSWORD,
    [string]$PgContainer = $env:IDMS_PG_CONTAINER,
    [string]$ReportPath
)

$ErrorActionPreference = 'Stop'

if ([string]::IsNullOrWhiteSpace($Password)) {
    throw 'PGPASSWORD environment variable or -Password parameter is required.'
}

$verifyDb = "idms_bcdr_verify_$(Get-Date -Format 'yyyyMMdd_HHmmss')"
$restoreScript = Join-Path $PSScriptRoot 'restore_idms.ps1'

$psqlCmd = Get-Command psql -ErrorAction SilentlyContinue
$dockerCmd = Get-Command docker -ErrorAction SilentlyContinue
if (-not $psqlCmd -and [string]::IsNullOrWhiteSpace($PgContainer) -and $dockerCmd) {
    $PgContainer = (& $dockerCmd.Source ps --filter 'ancestor=postgis/postgis' --format '{{.Names}}' | Select-Object -First 1)
    if ([string]::IsNullOrWhiteSpace($PgContainer)) {
        $PgContainer = (& $dockerCmd.Source ps --format '{{.Names}}' | Where-Object { $_ -match 'postgres|postgis' } | Select-Object -First 1)
    }
}

function Query-VerifyDb([string]$Db, [string]$Sql) {
    if ($psqlCmd) {
        $out = & $psqlCmd.Source -h $DbHost -p $Port -U $Username -d $Db -v ON_ERROR_STOP=1 -t -A -c $Sql
        if ($LASTEXITCODE -ne 0) {
            throw "psql query failed on '$Db'"
        }
        return ($out -join "`n").Trim()
    }
    $out = & $dockerCmd.Source exec -e "PGPASSWORD=$Password" $PgContainer psql -U $Username -d $Db -v ON_ERROR_STOP=1 -t -A -c $Sql
    if ($LASTEXITCODE -ne 0) {
        throw "docker exec psql failed on '$Db'"
    }
    return ($out -join "`n").Trim()
}

$hadEnvPw = -not [string]::IsNullOrWhiteSpace($env:PGPASSWORD)
$env:PGPASSWORD = $Password
try {
    Write-Host "[IDMS BCDR] Starting isolated restoration verification in ephemeral DB '$verifyDb'..."
    & $restoreScript `
        -BackupFile $BackupFile `
        -TargetDatabase $verifyDb `
        -DbHost $DbHost `
        -Port $Port `
        -Username $Username `
        -Password $Password `
        -PgContainer $PgContainer `
        -RecreateDatabase

    $expectedSchemas = @(
        'core', 'beneficiary', 'disaster', 'damage', 'logistics',
        'distribution', 'project', 'volunteer', 'workflow',
        'notification', 'document', 'audit', 'gis', 'analytics', 'ai'
    )
    $schemaRows = (Query-VerifyDb $verifyDb "SELECT schema_name FROM information_schema.schemata WHERE schema_name NOT LIKE 'pg_%' AND schema_name <> 'information_schema';") -split "`n" | ForEach-Object { $_.Trim() }
    $missingSchemas = $expectedSchemas | Where-Object { $_ -notin $schemaRows }
    if ($missingSchemas.Count -gt 0) {
        throw "Missing expected IDMS schemas after restore: $($missingSchemas -join ', ')"
    }

    $postgisVer = Query-VerifyDb $verifyDb 'SELECT PostGIS_Lib_Version();'
    $usersCount = [int](Query-VerifyDb $verifyDb 'SELECT COUNT(*) FROM core.users;')
    $unitsCount = [int](Query-VerifyDb $verifyDb 'SELECT COUNT(*) FROM core.administrative_units;')
    $auditCount = [int](Query-VerifyDb $verifyDb 'SELECT COUNT(*) FROM audit.audit_logs;')
    $aiConfigCount = [int](Query-VerifyDb $verifyDb 'SELECT COUNT(*) FROM ai.ai_configurations;')
    $triggerCount = [int](Query-VerifyDb $verifyDb "SELECT COUNT(*) FROM pg_trigger WHERE tgname = 'trg_prevent_audit_log_mutation';")

    if ($triggerCount -lt 1) {
        throw 'Audit append-only trigger trg_prevent_audit_log_mutation was NOT preserved after restore!'
    }

    $report = [ordered]@{
        verified_at = (Get-Date).ToString('o')
        backup_file = (Resolve-Path $BackupFile).Path
        ephemeral_database = $verifyDb
        schemas_verified = $expectedSchemas.Count
        postgis_version = $postgisVer
        audit_trigger_intact = ($triggerCount -ge 1)
        row_counts = [ordered]@{
            core_users = $usersCount
            core_administrative_units = $unitsCount
            audit_logs = $auditCount
            ai_configurations = $aiConfigCount
        }
        status = 'PASSED'
    }

    if (-not [string]::IsNullOrWhiteSpace($ReportPath)) {
        $report | ConvertTo-Json -Depth 4 | Set-Content -Path $ReportPath -Encoding UTF8
    }

    Write-Host "[IDMS BCDR] Verification PASSED on '$verifyDb' (PostGIS=$postgisVer, schemas=$($expectedSchemas.Count), units=$unitsCount, audit_logs=$auditCount)."
    $report | ConvertTo-Json -Depth 4
} finally {
    try {
        Query-VerifyDb 'postgres' "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '$verifyDb' AND pid <> pg_backend_pid();" | Out-Null
        Query-VerifyDb 'postgres' "DROP DATABASE IF EXISTS `"$verifyDb`";" | Out-Null
        Write-Host "[IDMS BCDR] Cleaned up ephemeral database '$verifyDb'."
    } catch {
        Write-Warning "Failed to drop ephemeral database '$verifyDb': $_"
    }
    if (-not $hadEnvPw) {
        Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue
    }
}
