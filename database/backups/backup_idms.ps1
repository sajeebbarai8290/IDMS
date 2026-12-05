param(
    [string]$DbHost = $(if ($env:IDMS_DB_HOST) { $env:IDMS_DB_HOST } else { '127.0.0.1' }),
    [int]$Port = $(if ($env:IDMS_DB_PORT) { [int]$env:IDMS_DB_PORT } else { 5433 }),
    [string]$Database = $(if ($env:IDMS_DB_NAME) { $env:IDMS_DB_NAME } else { 'idms_db' }),
    [string]$Username = $(if ($env:IDMS_DB_USER) { $env:IDMS_DB_USER } else { 'idms_user' }),
    [string]$Password = $env:PGPASSWORD,
    [string]$OutputDir = $(if ($env:IDMS_BACKUP_DIR) { $env:IDMS_BACKUP_DIR } else { Join-Path $PSScriptRoot 'archives' }),
    [int]$RetentionDays = $(if ($env:IDMS_RETENTION_DAYS) { [int]$env:IDMS_RETENTION_DAYS } else { 30 }),
    [string]$PgContainer = $env:IDMS_PG_CONTAINER,
    [string]$OffsiteDir = $env:IDMS_OFFSITE_DIR
)

$ErrorActionPreference = 'Stop'

if ([string]::IsNullOrWhiteSpace($Password)) {
    throw 'PGPASSWORD environment variable or -Password parameter is required.'
}

New-Item -ItemType Directory -Force -Path $OutputDir | Out-Null

$timestamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$baseName = "${Database}_${timestamp}"
$dumpPath = Join-Path $OutputDir "${baseName}.dump"
$shaPath = "${dumpPath}.sha256"
$manifestPath = Join-Path $OutputDir "${baseName}.manifest.json"
$latestLink = Join-Path $OutputDir "${Database}_latest.dump"
$latestSha = "${latestLink}.sha256"

$pgDumpCmd = Get-Command pg_dump -ErrorAction SilentlyContinue
$psqlCmd = Get-Command psql -ErrorAction SilentlyContinue

$hadEnvPw = -not [string]::IsNullOrWhiteSpace($env:PGPASSWORD)
$env:PGPASSWORD = $Password

try {
    if ($pgDumpCmd) {
        Write-Host "[IDMS BCDR] Running native pg_dump for database '${Database}' (${DbHost}:${Port})..."
        & $pgDumpCmd.Source -h $DbHost -p $Port -U $Username -d $Database -Fc -Z 9 --no-owner --no-privileges -f $dumpPath
        if ($LASTEXITCODE -ne 0) {
            throw "pg_dump exited with code $LASTEXITCODE"
        }
        $pgVersion = if ($psqlCmd) { (& $psqlCmd.Source -h $DbHost -p $Port -U $Username -d $Database -t -A -c 'SELECT version();' | Select-Object -First 1) } else { 'unknown' }
    } else {
        $dockerCmd = Get-Command docker -ErrorAction SilentlyContinue
        if (-not $dockerCmd) {
            throw 'Neither native pg_dump nor docker CLI was found on PATH.'
        }
        if ([string]::IsNullOrWhiteSpace($PgContainer)) {
            $PgContainer = (& $dockerCmd.Source ps --filter 'ancestor=postgis/postgis' --format '{{.Names}}' | Select-Object -First 1)
            if ([string]::IsNullOrWhiteSpace($PgContainer)) {
                $PgContainer = (& $dockerCmd.Source ps --format '{{.Names}}' | Where-Object { $_ -match 'postgres|postgis' } | Select-Object -First 1)
            }
        }
        if ([string]::IsNullOrWhiteSpace($PgContainer)) {
            throw 'Could not locate a running PostgreSQL/PostGIS Docker container. Specify -PgContainer explicitly.'
        }
        Write-Host "[IDMS BCDR] Running pg_dump inside container '${PgContainer}' for database '${Database}'..."
        $containerTmp = "/tmp/${baseName}.dump"
        & $dockerCmd.Source exec -e "PGPASSWORD=$Password" $PgContainer pg_dump -U $Username -d $Database -Fc -Z 9 --no-owner --no-privileges -f $containerTmp
        if ($LASTEXITCODE -ne 0) {
            throw "docker exec pg_dump failed with exit code $LASTEXITCODE"
        }
        & $dockerCmd.Source cp "${PgContainer}:${containerTmp}" $dumpPath
        if ($LASTEXITCODE -ne 0) {
            throw "docker cp failed with exit code $LASTEXITCODE"
        }
        & $dockerCmd.Source exec $PgContainer rm -f $containerTmp | Out-Null
        $pgVersion = (& $dockerCmd.Source exec -e "PGPASSWORD=$Password" $PgContainer psql -U $Username -d $Database -t -A -c 'SELECT version();' | Select-Object -First 1)
    }

    if (-not (Test-Path $dumpPath) -or (Get-Item $dumpPath).Length -eq 0) {
        throw "Backup archive is missing or empty: $dumpPath"
    }

    $hashObj = Get-FileHash -Path $dumpPath -Algorithm SHA256
    $sha256 = $hashObj.Hash.ToLowerInvariant()
    Set-Content -Path $shaPath -Value "$sha256  $(Split-Path $dumpPath -Leaf)" -Encoding Ascii

    $sizeBytes = (Get-Item $dumpPath).Length
    $manifest = [ordered]@{
        database = $Database
        host = $DbHost
        port = $Port
        created_at = (Get-Date).ToString('o')
        archive_file = (Split-Path $dumpPath -Leaf)
        sha256 = $sha256
        size_bytes = $sizeBytes
        postgres_version = ($pgVersion -as [string]).Trim()
        format = 'pg_dump_custom_compressed'
    }
    $manifest | ConvertTo-Json -Depth 4 | Set-Content -Path $manifestPath -Encoding UTF8

    Copy-Item -Path $dumpPath -Destination $latestLink -Force
    Set-Content -Path $latestSha -Value "$sha256  $(Split-Path $latestLink -Leaf)" -Encoding Ascii

    if (-not [string]::IsNullOrWhiteSpace($OffsiteDir)) {
        New-Item -ItemType Directory -Force -Path $OffsiteDir | Out-Null
        Copy-Item -Path $dumpPath, $shaPath, $manifestPath -Destination $OffsiteDir -Force
        Write-Host "[IDMS BCDR] Replicated archive & checksum to off-site directory: $OffsiteDir"
    }

    if ($RetentionDays -gt 0) {
        $cutoff = (Get-Date).AddDays(-$RetentionDays)
        Get-ChildItem -Path $OutputDir -Filter "${Database}_*.dump" | Where-Object {
            $_.Name -ne "${Database}_latest.dump" -and $_.LastWriteTime -lt $cutoff
        } | ForEach-Object {
            $oldBase = $_.FullName -replace '\.dump$', ''
            Remove-Item -Force -ErrorAction SilentlyContinue $_.FullName, "$($_.FullName).sha256", "${oldBase}.manifest.json"
        }
    }

    Write-Host "[IDMS BCDR] Backup succeeded: $dumpPath ($sizeBytes bytes, sha256=$sha256)"
    [PSCustomObject]$manifest | ConvertTo-Json -Compress
} finally {
    if (-not $hadEnvPw) {
        Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue
    }
}
