# IDMS GIS Security & Privacy Guide

## 1. Authentication & Authorization Controls
- **Keycloak OIDC JWT:** Every `/api/v1/gis/*` route sits inside `auth.keycloak` middleware (`KeycloakAuthenticate`) rejecting unauthenticated calls with `401`.
- **Laravel RBAC (`GisPolicy`):** Enforces granular permissions (`gis.map.view`, `gis.feature.manage`, `gis.geofence.manage`, `gis.boundary.import`, `gis.beneficiary_layer.view`) alongside statutory operational permissions.
- **Hierarchical 7-Tier Scoping:** All queries use `HasJurisdictionScope::inJurisdiction($user)` and validate optional `organization_id` filters so regional officers cannot view or mutate resources outside their administrative subtree (`403 Forbidden`).

## 2. Sensitive Personal Information (PII) Protection
- **Zero Public Beneficiary Publishing:** `beneficiary.households` and `volunteer.volunteers` are permanently excluded from GeoServer and blocked by `GeoServerService::proxyOgcRequest()` with `403 Forbidden`.
- **Published Layer Allowlist:** `GeoServerProxyController` enforces an active, published `SpatialLayer` allowlist over every OGC `LAYERS`/`typeName` requested and appends layer-aware server-side `CQL_FILTER` restrictions.
- **Redacted & Aggregated Endpoints:**
  - `/api/v1/gis/layers/beneficiaries/features`: removes `hoh_name_*`, `hoh_nid_*`, `hoh_mobile_*`, and street addresses (`pii_redacted: true`), restricts `ROLE_EXTERNAL_PARTNER` to administrative density clusters (`AGGREGATED_DENSITY_ONLY`), and records `GIS.BENEFICIARY_LAYER.ACCESSED` in `audit.audit_logs`.
  - `/api/v1/gis/analytics/beneficiary-density`: returns aggregated household counts & average vulnerability scores per administrative unit and logs `GIS.BENEFICIARY_DENSITY.ACCESSED`.

## 3. Input Validation & Audit Logging
- Polygon/LineString/Point geometries undergo WGS84 bounds validation, closed-ring normalization, and topology/overlap checks (`ST_IsValid`, `ST_Relate`).
- Geo-tag creation/updates/deletion, geofence edits, boundary imports, and beneficiary GIS reads write immutable records to `audit.audit_logs`.
- GeoServer and PostgreSQL credentials reside exclusively in server environment variables and never appear in React bundles or Git.
