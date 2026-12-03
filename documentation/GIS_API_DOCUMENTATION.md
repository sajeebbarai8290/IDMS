# IDMS GIS REST API Documentation (`/api/v1/gis/*`)

All endpoints require a valid Keycloak Bearer JWT (`auth.keycloak`) and enforce Laravel `GisPolicy` + 7-tier hierarchical scoping.

## 1. Dashboard, Provenance & GeoServer Proxy
- `GET /api/v1/gis/dashboard` — Redis-cached summary counts (`disasters`, `warehouses`, `distribution_points`, `response_centers`, `spatial_features`, `geofences`, `beneficiary_points`), boundary coverage, `dataset_sources`, accessible `layers`, `geoserver` workspace config, and filter lookups (`disaster_categories`, `damage_categories`, `organizations`, `disasters`, `response_operations`).
- `GET /api/v1/gis/geoserver/status` — Live GeoServer reachability & OGC endpoints (`wms_proxy_url`, `wfs_proxy_url`, `cql_scope_filter`).
- `GET /api/v1/gis/geoserver/wms` & `/wfs` — Authenticated OGC proxy validating published-layer allowlist, denying `beneficiary`/`household`/`volunteer` layers (`403`), and injecting layer-aware `CQL_FILTER`.
- `POST /api/v1/gis/boundaries/import` — Official GeoJSON boundary importer with topology & overlap validation (`gis.boundary.import`).
- `GET /api/v1/gis/boundaries/history` — Paginated boundary update & version audit history.

## 2. Layers, Heatmaps & Map Search
- `GET /api/v1/gis/layers/{layerCode}/features`
  - Layers: `admin_boundaries`, `disasters`, `affected_zones`, `warehouses`, `distribution_points`, `response_centers`, `damage_assessments`, `beneficiaries` (`gis.beneficiary_layer.view`), `spatial_features`, `geofences`.
  - Query Filters: `division_id`, `district_id`, `upazila_id`, `union_id`, `tier_level`, `disaster_category`, `severity_level`, `damage_category_id`, `organization_id`, `date_from`, `date_to`, `bbox`, `lat`/`lng`/`radius_km`, `polygon`, `per_page`, `page`.
- `GET /api/v1/gis/heatmap?source={disasters|damage_assessments|beneficiaries}` — Intensity weighted heatmap points.
- `GET /api/v1/gis/search?q=...` — Scoped bilingual search across administrative units, disasters, warehouses, distribution points, and spatial features.

## 3. Spatial Analytics, Geo-Tagging & Geo-Fencing
- `GET /api/v1/gis/analytics/administrative-summary?tier_level={DIVISION|DISTRICT|UPAZILA|UNION}` — Redis-cached area statistics across disasters, warehouses, distribution coverage, allocations, response centers, verified damage loss (BDT), and anonymized beneficiaries.
- `GET /api/v1/gis/analytics/beneficiary-density` — Protected aggregated density GeoJSON per administrative unit (`gis.beneficiary_layer.view`, zero PII, audited).
- `GET /api/v1/gis/analysis/warehouse-disaster-distances` — PostGIS/geodesic distance ranking (km) + live available stock between warehouses and active disasters.
- `POST /api/v1/gis/analysis/intersections` — Intersects Polygon/MultiPolygon AOI against active GIS layers (`ST_Intersects` semantics).
- `POST /api/v1/gis/analysis/measure` — Distance/length (`km`) or area (`km²`) via `EPSG:3106` (BTM) or WGS84 geodesic fallback.
- `GET /api/v1/gis/analysis/nearest` — Nearest warehouses/distribution points/disasters + active geofence check.
- `GET/POST /api/v1/gis/features` & `GET/PUT/PATCH/DELETE /api/v1/gis/features/{spatialFeature}` — Geo-tagging CRUD (`Point`, `LineString`, `Polygon`).
- `GET/POST /api/v1/gis/geofences`, `POST /api/v1/gis/geofences/check-point`, `DELETE /api/v1/gis/geofences/{geofence}` — Geo-fence management & containment evaluation.
