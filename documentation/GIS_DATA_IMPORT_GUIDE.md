# IDMS Official Bangladesh Geographic Data Import Guide

## 1. Sourcing Principles
IDMS **never fabricates synthetic administrative boundary polygons**. Administrative boundaries for Divisions (8), Districts (64), Upazilas (495), and Unions (4,500+) must be sourced from authorized agencies:
- **Bangladesh Bureau of Statistics (BBS)** / **LGED**
- **HDX Bangladesh COD-AB** (`https://data.humdata.org/dataset/cod-ab-bgd`, CRS: `EPSG:4326`, License: `CC BY-IGO`)

Required provenance metadata per import:
- `dataset_code`, `publisher`, `version`, `publication_date`, `crs` (`EPSG:4326`), and `license`.

---

## 2. Geometry & Topology Validation Pipeline
Before updating `core.administrative_units`:
1. GeoJSON is normalized to WGS84 (`EPSG:4326`) with closed linear rings and validated coordinate bounds.
2. Geometry type must be `Polygon` or `MultiPolygon`.
3. **Topology validation:** Runs PostGIS `ST_IsValid` + `ST_IsValidReason` on PostgreSQL (or ring self-intersection + non-zero area validation in fallback mode). Invalid geometries are rejected and recorded in `validation_errors`.
4. **Sibling Overlap Check:** Runs PostGIS `ST_Relate(..., 'T*T***T**')` against other units at the same `tier_level`. Overlapping interior polygons are blocked unless explicitly authorized (`allow_overlaps = true`).
5. Matched boundaries update `boundary_geojson`, `boundary_geom`, `centroid_geom`, provenance fields, and append an entry in `gis.boundary_import_histories`.

---

## 3. Import Procedures

### CLI Import
```bash
cd backend
php artisan gis:import-boundaries /path/to/bgd_adm2_bbs.geojson \
  --dataset-code=BBS_HDX_BGD_ADM_4326 \
  --publisher="Bangladesh Bureau of Statistics (BBS) / LGED" \
  --version="2024-COD-AB-v4" \
  --crs="EPSG:4326" \
  --license="CC BY-IGO"
```

### Authenticated API Import (`gis.boundary.import`)
Send `POST /api/v1/gis/boundaries/import` or use the **Datasets** tab on `/gis/dashboard`. Inspect version history via `GET /api/v1/gis/boundaries/history`.
