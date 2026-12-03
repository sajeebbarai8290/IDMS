<#
.SYNOPSIS
  Provisions the GeoServer 'idms' workspace, PostGIS store 'idms_postgis', WMS/WFS layers,
  SLD styles, Layer Groups, and API proxy role security on Windows.
.DESCRIPTION
  Reads credentials strictly from environment variables ($env:GEOSERVER_ADMIN_USER, $env:GEOSERVER_ADMIN_PASSWORD, $env:DB_PASSWORD).
#>
param(
    [string]$GeoServerRestUrl = $(if ($env:GEOSERVER_URL) { "$($env:GEOSERVER_URL.TrimEnd('/'))/rest" } else { "http://localhost:8090/geoserver/rest" }),
    [string]$DbHost = $(if ($env:DB_HOST) { $env:DB_HOST } else { "localhost" }),
    [string]$DbPort = $(if ($env:DB_PORT) { $env:DB_PORT } else { "5433" }),
    [string]$DbName = $(if ($env:DB_DATABASE) { $env:DB_DATABASE } else { "idms_db" }),
    [string]$DbUser = $(if ($env:DB_USERNAME) { $env:DB_USERNAME } else { "idms_user" })
)

if (-not $env:GEOSERVER_ADMIN_USER -or -not $env:GEOSERVER_ADMIN_PASSWORD -or -not $env:DB_PASSWORD) {
    Write-Error "Required environment variables missing: GEOSERVER_ADMIN_USER, GEOSERVER_ADMIN_PASSWORD, DB_PASSWORD."
    exit 1
}

$pair = "$($env:GEOSERVER_ADMIN_USER):$($env:GEOSERVER_ADMIN_PASSWORD)"
$encodedCreds = [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes($pair))
$headersJson = @{ Authorization = "Basic $encodedCreds"; "Content-Type" = "application/json" }
$headersSld = @{ Authorization = "Basic $encodedCreds"; "Content-Type" = "application/vnd.ogc.sld+xml" }
$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path

# Ensure GeoServer security role exists
try {
    Invoke-RestMethod -Uri "$GeoServerRestUrl/security/roles/role/ROLE_IDMS_API_PROXY" -Method Post -Headers $headersJson | Out-Null
    Write-Host "Security role 'ROLE_IDMS_API_PROXY' registered."
} catch {
    Write-Host "Security role 'ROLE_IDMS_API_PROXY' exists or skipped."
}

try {
    Invoke-RestMethod -Uri "$GeoServerRestUrl/workspaces" -Method Post -Headers $headersJson -Body '{"workspace":{"name":"idms"}}' | Out-Null
    Write-Host "Workspace 'idms' created."
} catch {
    Write-Host "Workspace 'idms' already exists."
}

$dsBody = @{
    dataStore = @{
        name = "idms_postgis"
        connectionParameters = @{
            entry = @(
                @{ "@key" = "host"; "$" = $DbHost },
                @{ "@key" = "port"; "$" = $DbPort },
                @{ "@key" = "database"; "$" = $DbName },
                @{ "@key" = "user"; "$" = $DbUser },
                @{ "@key" = "passwd"; "$" = $env:DB_PASSWORD },
                @{ "@key" = "dbtype"; "$" = "postgis" },
                @{ "@key" = "Expose primary keys"; "$" = "true" }
            )
        }
    }
} | ConvertTo-Json -Depth 6

try {
    Invoke-RestMethod -Uri "$GeoServerRestUrl/workspaces/idms/datastores" -Method Post -Headers $headersJson -Body $dsBody | Out-Null
    Write-Host "PostGIS datastore 'idms_postgis' created."
} catch {
    Write-Host "PostGIS datastore 'idms_postgis' already exists."
}

# Upload SLD Styles into 'idms' workspace
$styleMap = @{
    "administrative_units" = "idms_admin_boundary"
    "disaster_events"      = "idms_disaster_point"
    "warehouses"           = "idms_warehouse_point"
    "distribution_points"  = "idms_distribution_point"
    "response_centers"     = "idms_response_center"
    "geofences"            = "idms_geofence_polygon"
}

foreach ($styleName in ($styleMap.Values | Select-Object -Unique)) {
    $sldPath = Join-Path $scriptDir "styles/$styleName.sld"
    if (Test-Path $sldPath) {
        $sldContent = Get-Content -Raw -Path $sldPath
        try {
            Invoke-RestMethod -Uri "$GeoServerRestUrl/workspaces/idms/styles?name=$styleName" -Method Post -Headers $headersSld -Body $sldContent | Out-Null
            Write-Host "Uploaded style idms:$styleName"
        } catch {
            try {
                Invoke-RestMethod -Uri "$GeoServerRestUrl/workspaces/idms/styles/$styleName" -Method Put -Headers $headersSld -Body $sldContent | Out-Null
                Write-Host "Updated style idms:$styleName"
            } catch {
                Write-Host "Style idms:$styleName skipped."
            }
        }
    }
}

# Publish layers (excluding PII tables: households/volunteers)
$layers = @("administrative_units", "disaster_events", "warehouses", "distribution_points", "response_centers", "spatial_features", "geofences")
foreach ($tbl in $layers) {
    $ftBody = @{ featureType = @{ name = $tbl; nativeName = $tbl; srs = "EPSG:4326"; enabled = $true } } | ConvertTo-Json -Depth 4
    try {
        Invoke-RestMethod -Uri "$GeoServerRestUrl/workspaces/idms/datastores/idms_postgis/featuretypes" -Method Post -Headers $headersJson -Body $ftBody | Out-Null
        Write-Host "Published layer idms:$tbl"
    } catch {
        Write-Host "Layer idms:$tbl already exists or skipped."
    }

    if ($styleMap.ContainsKey($tbl)) {
        $sName = $styleMap[$tbl]
        $layerStyleBody = @{ layer = @{ defaultStyle = @{ name = "idms:$sName" } } } | ConvertTo-Json -Depth 4
        try {
            Invoke-RestMethod -Uri "$GeoServerRestUrl/layers/idms:$tbl" -Method Put -Headers $headersJson -Body $layerStyleBody | Out-Null
        } catch {}
    }
}

# Publish Layer Groups
$layerGroups = @(
    @{
        name = "national_base_layers"
        title = "IDMS National Administrative Boundaries"
        layers = @("idms:administrative_units")
    },
    @{
        name = "emergency_operations_group"
        title = "IDMS Integrated Emergency Operations Overlay"
        layers = @("idms:administrative_units", "idms:disaster_events", "idms:warehouses", "idms:distribution_points", "idms:response_centers", "idms:geofences")
    }
)

foreach ($lg in $layerGroups) {
    $pubList = @()
    foreach ($l in $lg.layers) {
        $pubList += @{ "@type" = "layer"; name = $l }
    }
    $lgBody = @{
        layerGroup = @{
            name = $lg.name
            title = $lg.title
            mode = "SINGLE"
            publishables = @{ published = $pubList }
        }
    } | ConvertTo-Json -Depth 6

    try {
        Invoke-RestMethod -Uri "$GeoServerRestUrl/workspaces/idms/layergroups" -Method Post -Headers $headersJson -Body $lgBody | Out-Null
        Write-Host "Published Layer Group idms:$($lg.name)"
    } catch {
        Write-Host "Layer Group idms:$($lg.name) already exists or skipped."
    }
}
