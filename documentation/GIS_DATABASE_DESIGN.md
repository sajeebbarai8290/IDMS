# IDMS GIS Database Design (`gis` & Core Spatial Schemas)

## 1. Coordinate Reference Systems
| Usage | SRID | Projection | Notes |
| :--- | :---: | :--- | :--- |
| Spatial Storage & GeoJSON | `EPSG:4326` | WGS 84 Geographic | All PostGIS `geometry(..., 4326)` columns & GeoJSON payloads |
| Web Tile Display | `EPSG:3857` | Web Mercator | OpenLayers viewport & GeoServer WMS cached tiles |
| Distance & Area Calculations | `EPSG:3106` | Gulshan 303 / Bangladesh Transverse Mercator (BTM) | Metric distance (`ST_Length`) & area (`ST_Area / 1e6`) calculations |

---

## 2. Reused Spatial Columns on Existing IDMS Tables (No Duplication)
- `core.administrative_units`: `boundary_geom` (`MultiPolygon, 4326`, GiST), `centroid_geom` (`Point, 4326`, GiST), `boundary_geojson`, `boundary_source`, `boundary_version`, `boundary_crs`, `boundary_license`.
- `disaster.disaster_events`: `location_geom` (`Point, 4326`, GiST), `affected_zone_geom` (`MultiPolygon, 4326`, GiST).
- `disaster.disaster_locations`: `location_geom` (`Point, 4326`, GiST), `boundary_geojson`.
- `logistics.warehouses`: `location_geom` (`Point, 4326`, GiST).
- `distribution.distribution_points` & `distribution.distribution_vouchers`: `location_geom` (`Point, 4326`, GiST) added & indexed by GIS migrations.
- `response.response_centers`: `location_geom` (`Point, 4326`, GiST).
- `damage.damage_assessments`: `location_geom` (`Point, 4326`, GiST) & `damage_area_geom`.

---

## 3. Centralized `gis` Schema Tables
- **`gis.spatial_dataset_sources`**: Tracks official administrative boundary datasets (`dataset_code`, `publisher`, `version`, `publication_date`, `crs`, `license`, `source_url`, `tier_coverage`, `features_imported`, `validation_status`, `valid_geometries_count`, `invalid_geometries_count`, `overlapping_geometries_count`, `validation_errors`, `imported_by`, `imported_at`).
- **`gis.boundary_import_histories`**: Append-only audit history per imported unit linking `spatial_dataset_source_id` &rarr; `administrative_unit_id`, tracking `previous_version`, `new_version`, `previous_crs`, `new_crs`, `action_type` (`CREATED`/`UPDATED`), `topology_valid`, `overlap_detected`, and `imported_by`.
- **`gis.spatial_layers`**: Catalog of OpenLayers and GeoServer WMS/WFS layers (`layer_code`, `geoserver_workspace`, `geoserver_layer_name`, `geometry_type`, `service_mode`, `access_level`, `required_permission`, `supports_clustering`, `supports_heatmap`, `is_geoserver_published`).
- **`gis.spatial_features`**: Geo-tagged features (`POINT`, `LINESTRING`, `POLYGON`, `MULTILINESTRING`, `MULTIPOLYGON`) with PostGIS `geom` (`geometry(Geometry, 4326)`, GiST index), FK to `core.administrative_units(id)` and optional `disaster.disaster_events(id)`, plus BTM computed `area_sq_km` and `length_km`.
- **`gis.geofences`**: Active hazard exclusion, evacuation, relief service, warehouse buffer, and distribution perimeter polygons/circles (`fence_geom` GiST index, `radius_meters`, `area_sq_km`, `alert_on_entry`, `alert_on_exit`).
