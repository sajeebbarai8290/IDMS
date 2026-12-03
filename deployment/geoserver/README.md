# IDMS GeoServer Configuration Guide

## 1. Architecture Overview

IDMS uses **GeoServer 2.25+** backed by **PostgreSQL 16 + PostGIS 3.4** (`idms_postgis`) and served to the React + OpenLayers frontend strictly through Nginx (`/geoserver/`) and the authenticated Laravel OGC Proxy (`/api/v1/gis/geoserver/wms` and `/api/v1/gis/geoserver/wfs`).

### Security Principles
1. **Zero Public PII Layers**: `beneficiary.households` is NEVER published as a GeoServer layer or public WFS feature type. Protected beneficiary locations are served solely through `/api/v1/gis/layers/beneficiaries/features` after Keycloak JWT validation, Laravel `GisPolicy::viewBeneficiaries` authorization, field redaction, partner aggregation, and Audit Trail logging.
2. **Server-Side CQL Scoping**: `GeoServerProxyController` appends `ancestry_path LIKE '<user_scope>%'` dynamically for regional users (`ROLE_DEPUTY_COMMISSIONER`, `ROLE_UNO`, `ROLE_PIO`, etc.) before forwarding to GeoServer.
3. **Strict Layer ACLs**: Copy `deployment/geoserver/layers.properties` into `GEOSERVER_DATA_DIR/security/layers.properties` with `mode=HIDE`.

---

## 2. Starting GeoServer (Docker Compose)

Set environment variables in `.env` (never commit real passwords):

```env
GEOSERVER_URL=http://localhost:8090/geoserver
GEOSERVER_WORKSPACE=idms
GEOSERVER_DATASTORE=idms_postgis
GEOSERVER_ADMIN_USER=admin
GEOSERVER_ADMIN_PASSWORD=<strong-secret>
```

Start PostgreSQL/PostGIS and GeoServer:

```bash
cd deployment/docker
docker compose up -d postgres geoserver
```

Verify GeoServer health:
- Web UI: `http://localhost:8090/geoserver/web/`
- Laravel API Health: `GET /api/v1/gis/geoserver/status`

---

## 3. Provisioning Workspaces, Stores, and WMS/WFS Layers

Run the automated provisioning script:

- **Windows (PowerShell)**:
  ```powershell
  ./deployment/geoserver/provision_geoserver.ps1
  ```
- **Linux/macOS**:
  ```bash
  chmod +x deployment/geoserver/provision_geoserver.sh
  ./deployment/geoserver/provision_geoserver.sh
  ```

### Published Layers in Workspace `idms`

| GeoServer Layer Name | Source Table | Geometry Type | Native CRS | Display CRS |
| :--- | :--- | :--- | :--- | :--- |
| `idms:administrative_units` | `core.administrative_units` | `MultiPolygon` | `EPSG:4326` | `EPSG:3857` |
| `idms:disaster_events` | `disaster.disaster_events` | `Point` / `MultiPolygon` | `EPSG:4326` | `EPSG:3857` |
| `idms:warehouses` | `logistics.warehouses` | `Point` | `EPSG:4326` | `EPSG:3857` |
| `idms:distribution_points` | `distribution.distribution_points` | `Point` | `EPSG:4326` | `EPSG:3857` |
| `idms:spatial_features` | `gis.spatial_features` | `Geometry (Point/Line/Polygon)` | `EPSG:4326` | `EPSG:3857` |
| `idms:geofences` | `gis.geofences` | `Geometry (Polygon)` | `EPSG:4326` | `EPSG:3857` |

### SLD Symbology Styles
Upload `deployment/geoserver/styles/idms_admin_boundary.sld` and `deployment/geoserver/styles/idms_disaster_point.sld` in GeoServer **Styles** and bind them to `idms:administrative_units` and `idms:disaster_events`.

---

## 4. Official Bangladesh Administrative Boundary Datasets

IDMS **does not fabricate administrative boundary polygons**. Obtain verified boundary files from official sources:

- **BBS (Bangladesh Bureau of Statistics)** / **LGED**: ADM1 (Division), ADM2 (District), ADM3 (Upazila), ADM4 (Union) GeoCodes & polygons
- **HDX Bangladesh COD-AB**: `https://data.humdata.org/dataset/cod-ab-bgd` (`EPSG:4326`, License: `CC BY-IGO`)

Import boundaries via CLI or Admin API:

```bash
php artisan gis:import-boundaries path/to/bgd_admbnda_adm2_bbs.geojson \
  --dataset-code=BBS_HDX_BGD_ADM_4326 \
  --publisher="Bangladesh Bureau of Statistics (BBS) / LGED" \
  --version="2024-COD-AB-v4" \
  --crs="EPSG:4326" \
  --license="CC BY-IGO"
```

All imports record provenance metadata in `gis.spatial_dataset_sources` and `core.administrative_units`.
