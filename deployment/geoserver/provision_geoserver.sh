#!/usr/bin/env bash
# Provisions the GeoServer 'idms' workspace, 'idms_postgis' store, SLD styles,
# Layer Groups, and published layers (strictly excluding PII tables).
set -euo pipefail

GS_URL="${GEOSERVER_URL:-http://localhost:8090/geoserver/rest}"
GS_USER="${GEOSERVER_ADMIN_USER:?Set GEOSERVER_ADMIN_USER}"
GS_PASS="${GEOSERVER_ADMIN_PASSWORD:?Set GEOSERVER_ADMIN_PASSWORD}"
PG_HOST="${DB_HOST:-postgres}"
PG_PORT="${DB_PORT:-5432}"
PG_DB="${DB_DATABASE:-idms_db}"
PG_USER="${DB_USERNAME:-idms_user}"
PG_PASS="${DB_PASSWORD:?Set DB_PASSWORD}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "0. Ensuring ROLE_IDMS_API_PROXY role..."
curl -sf -u "$GS_USER:$GS_PASS" -X POST "$GS_URL/security/roles/role/ROLE_IDMS_API_PROXY" || true

echo "1. Creating 'idms' workspace..."
curl -sf -u "$GS_USER:$GS_PASS" -X POST "$GS_URL/workspaces" \
  -H "Content-Type: application/json" \
  -d '{"workspace":{"name":"idms"}}' || true

echo "2. Registering PostGIS DataStore 'idms_postgis'..."
curl -sf -u "$GS_USER:$GS_PASS" -X POST "$GS_URL/workspaces/idms/datastores" \
  -H "Content-Type: application/json" \
  -d "{
    \"dataStore\": {
      \"name\": \"idms_postgis\",
      \"connectionParameters\": {
        \"entry\": [
          {\"@key\":\"host\",\"$\":\"$PG_HOST\"},
          {\"@key\":\"port\",\"$\":\"$PG_PORT\"},
          {\"@key\":\"database\",\"$\":\"$PG_DB\"},
          {\"@key\":\"user\",\"$\":\"$PG_USER\"},
          {\"@key\":\"passwd\",\"$\":\"$PG_PASS\"},
          {\"@key\":\"dbtype\",\"$\":\"postgis\"},
          {\"@key\":\"Expose primary keys\",\"$\":\"true\"}
        ]
      }
    }
  }" || true

echo "3. Uploading SLD styles..."
for sld in "$SCRIPT_DIR"/styles/*.sld; do
  sname="$(basename "$sld" .sld)"
  curl -sf -u "$GS_USER:$GS_PASS" -X POST "$GS_URL/workspaces/idms/styles?name=$sname" \
    -H "Content-Type: application/vnd.ogc.sld+xml" --data-binary @"$sld" || \
  curl -sf -u "$GS_USER:$GS_PASS" -X PUT "$GS_URL/workspaces/idms/styles/$sname" \
    -H "Content-Type: application/vnd.ogc.sld+xml" --data-binary @"$sld" || true
done

echo "4. Publishing layers (excluding protected PII beneficiary/volunteer tables)..."
for spec in \
  "administrative_units:idms_admin_boundary" \
  "disaster_events:idms_disaster_point" \
  "warehouses:idms_warehouse_point" \
  "distribution_points:idms_distribution_point" \
  "response_centers:idms_response_center" \
  "spatial_features:" \
  "geofences:idms_geofence_polygon"; do
  IFS=':' read -r table_name style_name <<< "$spec"
  echo " - Publishing idms:$table_name..."
  curl -sf -u "$GS_USER:$GS_PASS" -X POST \
    "$GS_URL/workspaces/idms/datastores/idms_postgis/featuretypes" \
    -H "Content-Type: application/json" \
    -d "{\"featureType\":{\"name\":\"$table_name\",\"nativeName\":\"$table_name\",\"srs\":\"EPSG:4326\",\"enabled\":true}}" || true
  if [ -n "$style_name" ]; then
    curl -sf -u "$GS_USER:$GS_PASS" -X PUT "$GS_URL/layers/idms:$table_name" \
      -H "Content-Type: application/json" \
      -d "{\"layer\":{\"defaultStyle\":{\"name\":\"idms:$style_name\"}}}" || true
  fi
done

echo "5. Publishing Layer Groups..."
curl -sf -u "$GS_USER:$GS_PASS" -X POST "$GS_URL/workspaces/idms/layergroups" \
  -H "Content-Type: application/json" \
  -d '{"layerGroup":{"name":"emergency_operations_group","title":"IDMS Integrated Emergency Operations Overlay","mode":"SINGLE","publishables":{"published":[{"@type":"layer","name":"idms:administrative_units"},{"@type":"layer","name":"idms:disaster_events"},{"@type":"layer","name":"idms:warehouses"},{"@type":"layer","name":"idms:distribution_points"},{"@type":"layer","name":"idms:response_centers"},{"@type":"layer","name":"idms:geofences"}]}}}' || true

echo "GeoServer provisioning finished."
