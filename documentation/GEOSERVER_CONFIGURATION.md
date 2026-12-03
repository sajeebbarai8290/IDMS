# IDMS GeoServer Configuration Guide

## 1. Workspace & DataStore
- **Service Image:** `docker.osgeo.org/geoserver:2.25.3` (`idms_geoserver` on port `8090`, proxied at `/geoserver/`).
- **Workspace:** `idms`
- **PostGIS DataStore:** `idms_postgis` connecting to `postgres:5432` (`idms_db`) over internal Docker network using environment-supplied credentials.
- **Security Role:** `ROLE_IDMS_API_PROXY` paired with `deployment/geoserver/layers.properties` (`mode=HIDE`).

## 2. Published OGC Layers (Zero Public PII)
| GeoServer Layer | PostGIS Table | Style (SLD) | Notes |
| :--- | :--- | :--- | :--- |
| `idms:administrative_units` | `core.administrative_units` | `idms:idms_admin_boundary` | Filtered by user `ancestry_path` CQL |
| `idms:disaster_events` | `disaster.disaster_events` | `idms:idms_disaster_point` | Epicenters & hazard events |
| `idms:warehouses` | `logistics.warehouses` | `idms:idms_warehouse_point` | Regional & district godowns |
| `idms:distribution_points` | `distribution.distribution_points` | `idms:idms_distribution_point` | Distribution centers |
| `idms:response_centers` | `response.response_centers` | `idms:idms_response_center` | Emergency Operations Centers |
| `idms:spatial_features` | `gis.spatial_features` | Default | Geo-tagged routes, embankments & zones |
| `idms:geofences` | `gis.geofences` | `idms:idms_geofence_polygon` | Exclusion & evacuation perimeters |

> [!CAUTION]
> `beneficiary.households` and `volunteer.volunteers` are **strictly excluded** from GeoServer and blocked by `GeoServerService::proxyOgcRequest()` with `HTTP 403`.

## 3. Layer Groups & SLD Styles
- **Layer Groups:** `idms:national_base_layers` (`administrative_units`) and `idms:emergency_operations_group` (`administrative_units`, `disaster_events`, `warehouses`, `distribution_points`, `response_centers`, `geofences`).
- **SLD Templates:** Stored in `deployment/geoserver/styles/` and uploaded automatically via `./deployment/geoserver/provision_geoserver.ps1` or `.sh`.
