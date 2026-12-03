<?php

namespace App\Modules\Gis\Services;

use App\Core\Models\AdministrativeUnit;
use App\Modules\Gis\Models\Geofence;
use App\Modules\Gis\Models\SpatialFeature;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Centralized PostGIS & Geodesic Spatial Geometry Service for IDMS.
 *
 * Supports PostgreSQL + PostGIS (ST_SetSRID, ST_GeomFromGeoJSON, ST_Transform EPSG:3106 BTM,
 * ST_Intersects, ST_Within, ST_DWithin) as well as pure-PHP geodesic/ray-casting fallbacks
 * for SQLite unit/feature test environments.
 */
class PostGisGeometryService
{
    private const EARTH_RADIUS_KM = 6371.0088;

    public const SUPPORTED_GEOMETRY_TYPES = [
        'Point',
        'LineString',
        'Polygon',
        'MultiPoint',
        'MultiLineString',
        'MultiPolygon',
    ];

    /**
     * Validate and normalize a GeoJSON Geometry or Feature array.
     */
    public function normalizeGeometry(array $input): array
    {
        $geometry = ($input['type'] ?? null) === 'Feature'
            ? ($input['geometry'] ?? [])
            : $input;

        $type = $geometry['type'] ?? null;
        $coordinates = $geometry['coordinates'] ?? null;

        if (!in_array($type, self::SUPPORTED_GEOMETRY_TYPES, true) || !is_array($coordinates) || empty($coordinates)) {
            throw new InvalidArgumentException('Invalid GeoJSON geometry. Supported types: Point, LineString, Polygon, MultiPoint, MultiLineString, MultiPolygon.');
        }

        if ($type === 'Polygon') {
            $geometry['coordinates'] = $this->closePolygonRings($coordinates);
        } elseif ($type === 'MultiPolygon') {
            $geometry['coordinates'] = array_map(fn (array $poly) => $this->closePolygonRings($poly), $coordinates);
        }

        $this->validateCoordinatesBounds($geometry);

        return $geometry;
    }

    /**
     * Compute representative centroid [lat, lng] for any normalized GeoJSON geometry.
     *
     * @return array{lat: float, lng: float}
     */
    public function extractCentroid(array $geometry): array
    {
        $points = [];
        $this->collectCoordinatePairs($geometry['coordinates'] ?? [], $points);

        if (empty($points)) {
            throw new InvalidArgumentException('Geometry contains no valid coordinates.');
        }

        $count = count($points);
        $sumLng = 0.0;
        $sumLat = 0.0;
        foreach ($points as [$lng, $lat]) {
            $sumLng += $lng;
            $sumLat += $lat;
        }

        return [
            'lat' => round($sumLat / $count, 7),
            'lng' => round($sumLng / $count, 7),
        ];
    }

    /**
     * Haversine geodesic distance in kilometers between two WGS84 points.
     */
    public function haversineDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round(self::EARTH_RADIUS_KM * $c, 4);
    }

    /**
     * Calculate line length in kilometers using PostGIS BTM (EPSG:3106) or Haversine sum.
     */
    public function calculateLineLengthKm(array $geometry): float
    {
        $type = $geometry['type'] ?? '';
        if (!in_array($type, ['LineString', 'MultiLineString'], true)) {
            return 0.0;
        }

        if (DB::getDriverName() === 'pgsql') {
            $json = json_encode($geometry);
            $row = DB::selectOne(
                "SELECT ST_Length(ST_Transform(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), 3106)) / 1000.0 AS km",
                [$json]
            );
            if ($row && $row->km !== null) {
                return round((float) $row->km, 4);
            }
        }

        $lines = $type === 'LineString'
            ? [$geometry['coordinates']]
            : $geometry['coordinates'];

        $totalKm = 0.0;
        foreach ($lines as $line) {
            for ($i = 1, $n = count($line); $i < $n; $i++) {
                $totalKm += $this->haversineDistanceKm(
                    (float) $line[$i - 1][1],
                    (float) $line[$i - 1][0],
                    (float) $line[$i][1],
                    (float) $line[$i][0]
                );
            }
        }

        return round($totalKm, 4);
    }

    /**
     * Calculate polygon area in square kilometers using PostGIS BTM (EPSG:3106) or spherical excess fallback.
     */
    public function calculatePolygonAreaSqKm(array $geometry): float
    {
        $type = $geometry['type'] ?? '';
        if (!in_array($type, ['Polygon', 'MultiPolygon'], true)) {
            return 0.0;
        }

        if (DB::getDriverName() === 'pgsql') {
            $json = json_encode($geometry);
            $row = DB::selectOne(
                "SELECT ST_Area(ST_Transform(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), 3106)) / 1000000.0 AS sq_km",
                [$json]
            );
            if ($row && $row->sq_km !== null) {
                return round(abs((float) $row->sq_km), 4);
            }
        }

        $polygons = $type === 'Polygon'
            ? [$geometry['coordinates']]
            : $geometry['coordinates'];

        $totalSqKm = 0.0;
        foreach ($polygons as $poly) {
            if (!empty($poly[0])) {
                $totalSqKm += $this->sphericalRingAreaSqKm($poly[0]);
            }
            for ($h = 1, $hn = count($poly); $h < $hn; $h++) {
                $totalSqKm -= $this->sphericalRingAreaSqKm($poly[$h]);
            }
        }

        return round(max(0.0, $totalSqKm), 4);
    }

    /**
     * Evaluate arbitrary distance or area measurement for a GeoJSON geometry or point pair.
     */
    public function measure(array $payload): array
    {
        if (isset($payload['from_lat'], $payload['from_lng'], $payload['to_lat'], $payload['to_lng'])) {
            $km = $this->haversineDistanceKm(
                (float) $payload['from_lat'],
                (float) $payload['from_lng'],
                (float) $payload['to_lat'],
                (float) $payload['to_lng']
            );

            return [
                'measurement_type' => 'POINT_TO_POINT_DISTANCE',
                'crs' => DB::getDriverName() === 'pgsql' ? 'EPSG:3106 (BTM)' : 'WGS84 Geodesic',
                'distance_km' => $km,
                'distance_meters' => round($km * 1000, 2),
                'area_sq_km' => null,
                'area_hectares' => null,
            ];
        }

        $geometry = $this->normalizeGeometry($payload['geometry'] ?? []);
        $type = $geometry['type'];

        if (in_array($type, ['LineString', 'MultiLineString'], true)) {
            $km = $this->calculateLineLengthKm($geometry);
            return [
                'measurement_type' => 'POLYLINE_LENGTH',
                'crs' => DB::getDriverName() === 'pgsql' ? 'EPSG:3106 (BTM)' : 'WGS84 Geodesic',
                'distance_km' => $km,
                'distance_meters' => round($km * 1000, 2),
                'area_sq_km' => null,
                'area_hectares' => null,
            ];
        }

        if (in_array($type, ['Polygon', 'MultiPolygon'], true)) {
            $sqKm = $this->calculatePolygonAreaSqKm($geometry);
            return [
                'measurement_type' => 'POLYGON_AREA',
                'crs' => DB::getDriverName() === 'pgsql' ? 'EPSG:3106 (BTM)' : 'WGS84 Spherical',
                'distance_km' => null,
                'distance_meters' => null,
                'area_sq_km' => $sqKm,
                'area_hectares' => round($sqKm * 100, 2),
            ];
        }

        return [
            'measurement_type' => 'POINT_COORDINATE',
            'crs' => 'EPSG:4326',
            'distance_km' => 0.0,
            'distance_meters' => 0.0,
            'area_sq_km' => 0.0,
            'area_hectares' => 0.0,
        ];
    }

    /**
     * Check whether a WGS84 point lies inside a GeoJSON Polygon/MultiPolygon or Geofence.
     */
    public function isPointInGeoJsonPolygon(float $lat, float $lng, array $geometry): bool
    {
        if (DB::getDriverName() === 'pgsql') {
            $json = json_encode($geometry);
            $row = DB::selectOne(
                "SELECT ST_Intersects(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), ST_SetSRID(ST_MakePoint(?, ?), 4326)) AS inside",
                [$json, $lng, $lat]
            );
            return (bool) ($row->inside ?? false);
        }

        $type = $geometry['type'] ?? '';
        if ($type === 'Polygon') {
            return $this->pointInPolygonRings($lng, $lat, $geometry['coordinates'] ?? []);
        }
        if ($type === 'MultiPolygon') {
            foreach ($geometry['coordinates'] ?? [] as $poly) {
                if ($this->pointInPolygonRings($lng, $lat, $poly)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check a WGS84 point against a Geofence record (supports POLYGON, MULTIPOLYGON, and CIRCLE radius).
     *
     * @return array{inside: bool, distance_to_center_km: float|null}
     */
    public function evaluateGeofencePoint(Geofence $geofence, float $lat, float $lng): array
    {
        $distanceKm = ($geofence->center_lat !== null && $geofence->center_lng !== null)
            ? $this->haversineDistanceKm($lat, $lng, (float) $geofence->center_lat, (float) $geofence->center_lng)
            : null;

        if ($geofence->geometry_type === 'CIRCLE' || ($geofence->radius_meters !== null && empty($geofence->geometry_geojson['coordinates']))) {
            $inside = $distanceKm !== null && ($distanceKm * 1000.0) <= (float) $geofence->radius_meters;
            return ['inside' => $inside, 'distance_to_center_km' => $distanceKm];
        }

        $geojson = $geofence->geometry_geojson ?? [];
        if (empty($geojson)) {
            return ['inside' => false, 'distance_to_center_km' => $distanceKm];
        }

        return [
            'inside' => $this->isPointInGeoJsonPolygon($lat, $lng, $geojson),
            'distance_to_center_km' => $distanceKm,
        ];
    }

    /**
     * Sync PostGIS geometry column on gis.spatial_features when running on pgsql.
     */
    public function syncSpatialFeatureGeometry(SpatialFeature $feature): void
    {
        if (DB::getDriverName() !== 'pgsql' || empty($feature->geometry_geojson)) {
            return;
        }

        $json = json_encode($feature->geometry_geojson);
        DB::update(
            "UPDATE gis.spatial_features SET geom = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) WHERE id = ?",
            [$json, $feature->id]
        );
    }

    /**
     * Sync PostGIS geometry column on gis.geofences when running on pgsql.
     */
    public function syncGeofenceGeometry(Geofence $geofence): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if ($geofence->geometry_type === 'CIRCLE' && $geofence->center_lat !== null && $geofence->center_lng !== null && $geofence->radius_meters) {
            DB::update(
                "UPDATE gis.geofences SET fence_geom = ST_Transform(ST_Buffer(ST_Transform(ST_SetSRID(ST_MakePoint(?, ?), 4326), 3106), ?), 4326) WHERE id = ?",
                [(float) $geofence->center_lng, (float) $geofence->center_lat, (float) $geofence->radius_meters, $geofence->id]
            );
            return;
        }

        if (!empty($geofence->geometry_geojson)) {
            $json = json_encode($geofence->geometry_geojson);
            DB::update(
                "UPDATE gis.geofences SET fence_geom = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) WHERE id = ?",
                [$json, $geofence->id]
            );
        }
    }

    /**
     * Validate Polygon / MultiPolygon topology (ST_IsValid on PostGIS + ring/self-intersection check in PHP fallback).
     *
     * @return array{valid: bool, reason: string|null}
     */
    public function validatePolygonTopology(array $geometry): array
    {
        $type = $geometry['type'] ?? '';
        if (!in_array($type, ['Polygon', 'MultiPolygon'], true)) {
            return ['valid' => false, 'reason' => 'Geometry must be Polygon or MultiPolygon.'];
        }

        if (DB::getDriverName() === 'pgsql') {
            $json = json_encode($geometry);
            $row = DB::selectOne(
                "SELECT ST_IsValid(g) AS valid, ST_IsValidReason(g) AS reason FROM (SELECT ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) AS g) s",
                [$json]
            );

            return [
                'valid' => (bool) ($row->valid ?? false),
                'reason' => ($row->valid ?? false) ? null : (string) ($row->reason ?? 'Invalid PostGIS topology.'),
            ];
        }

        $polygons = $type === 'Polygon' ? [$geometry['coordinates']] : ($geometry['coordinates'] ?? []);
        foreach ($polygons as $poly) {
            if (empty($poly[0]) || count($poly[0]) < 4) {
                return ['valid' => false, 'reason' => 'Polygon exterior ring must contain at least 4 coordinates.'];
            }
            if ($this->ringHasSelfIntersection($poly[0])) {
                return ['valid' => false, 'reason' => 'Polygon boundary ring has self-intersection (bowtie topology).'];
            }
        }

        if ($this->calculatePolygonAreaSqKm($geometry) <= 0.0) {
            return ['valid' => false, 'reason' => 'Degenerate zero-area polygon geometry.'];
        }

        return ['valid' => true, 'reason' => null];
    }

    /**
     * Check whether a candidate polygon overlaps with any other same-tier sibling unit already stored.
     *
     * @return array{overlaps: bool, overlapping_codes: array<int, string>}
     */
    public function detectSiblingPolygonOverlap(AdministrativeUnit $targetUnit, array $geometry): array
    {
        if (DB::getDriverName() === 'pgsql') {
            $json = json_encode($geometry);
            $rows = DB::select(
                "SELECT code FROM core.administrative_units
                 WHERE tier_level = ? AND id <> ? AND boundary_geom IS NOT NULL
                   AND ST_Relate(ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)), boundary_geom, 'T*T***T**')
                 LIMIT 5",
                [$targetUnit->tier_level, $targetUnit->id, $json]
            );

            $codes = array_map(fn ($r) => (string) $r->code, $rows);
            return ['overlaps' => !empty($codes), 'overlapping_codes' => $codes];
        }

        // Pure-PHP interior overlap test against same-tier administrative units having boundary_geojson
        $siblings = AdministrativeUnit::where('tier_level', $targetUnit->tier_level)
            ->where('id', '<>', $targetUnit->id)
            ->whereNotNull('boundary_geojson')
            ->get(['id', 'code', 'boundary_geojson']);

        $overlappingCodes = [];
        $candidateBbox = $this->extractBoundingBox($geometry);
        $candidateCentroid = $this->extractCentroid($geometry);

        foreach ($siblings as $sibling) {
            $sibGeom = $sibling->boundary_geojson;
            if (empty($sibGeom['coordinates'])) {
                continue;
            }
            $sibBbox = $this->extractBoundingBox($sibGeom);
            if (!$this->bboxesOverlapStrictly($candidateBbox, $sibBbox)) {
                continue;
            }
            $sibCentroid = $this->extractCentroid($sibGeom);
            if (
                $this->isPointInGeoJsonPolygon($candidateCentroid['lat'], $candidateCentroid['lng'], $sibGeom)
                || $this->isPointInGeoJsonPolygon($sibCentroid['lat'], $sibCentroid['lng'], $geometry)
            ) {
                $overlappingCodes[] = $sibling->code;
            }
        }

        return ['overlaps' => !empty($overlappingCodes), 'overlapping_codes' => $overlappingCodes];
    }

    /**
     * Sync PostGIS boundary & centroid geometries on core.administrative_units when running on pgsql.
     */
    public function syncAdminUnitBoundaryGeometry(AdministrativeUnit $unit): void
    {
        if (DB::getDriverName() !== 'pgsql' || empty($unit->boundary_geojson)) {
            return;
        }

        $json = json_encode($unit->boundary_geojson);
        DB::update(
            "UPDATE core.administrative_units
             SET boundary_geom = ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)),
                 centroid_geom = ST_Centroid(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))
             WHERE id = ?",
            [$json, $json, $unit->id]
        );
    }

    /**
     * Apply spatial bounding box filter to any query having lat/lng or geometry columns.
     */
    public function applyBboxFilterToLatLng(Builder $query, string $bboxCsv, string $latCol = 'latitude', string $lngCol = 'longitude'): Builder
    {
        $parts = array_map('floatval', array_filter(explode(',', $bboxCsv), fn ($v) => is_numeric(trim($v))));
        if (count($parts) !== 4) {
            return $query;
        }

        [$minLng, $minLat, $maxLng, $maxLat] = $parts;

        return $query->whereNotNull($latCol)
            ->whereNotNull($lngCol)
            ->whereBetween($latCol, [$minLat, $maxLat])
            ->whereBetween($lngCol, [$minLng, $maxLng]);
    }

    /**
     * Apply spatial filter (bbox, radius, and/or polygon) to a GeoJSON feature array.
     *
     * @param  array<int, array>  $features
     * @return array<int, array>
     */
    public function filterGeoJsonFeatures(array $features, ?string $bboxCsv = null, ?array $radiusFilter = null, ?array $polygonGeometry = null): array
    {
        $bbox = null;
        if ($bboxCsv) {
            $parts = array_map('floatval', array_filter(explode(',', $bboxCsv), fn ($v) => is_numeric(trim($v))));
            if (count($parts) === 4) {
                $bbox = $parts; // [minLng, minLat, maxLng, maxLat]
            }
        }

        return array_values(array_filter($features, function (array $feature) use ($bbox, $radiusFilter, $polygonGeometry) {
            $geom = $feature['geometry'] ?? null;
            if (empty($geom) || empty($geom['coordinates'])) {
                return false;
            }

            $centroid = $this->extractCentroid($geom);
            $lat = $centroid['lat'];
            $lng = $centroid['lng'];

            if ($bbox !== null) {
                [$minLng, $minLat, $maxLng, $maxLat] = $bbox;
                if ($lng < $minLng || $lng > $maxLng || $lat < $minLat || $lat > $maxLat) {
                    return false;
                }
            }

            if ($radiusFilter !== null && isset($radiusFilter['lat'], $radiusFilter['lng'], $radiusFilter['radius_km'])) {
                $dist = $this->haversineDistanceKm(
                    $lat,
                    $lng,
                    (float) $radiusFilter['lat'],
                    (float) $radiusFilter['lng']
                );
                if ($dist > (float) $radiusFilter['radius_km']) {
                    return false;
                }
            }

            if ($polygonGeometry !== null) {
                if (!$this->isPointInGeoJsonPolygon($lat, $lng, $polygonGeometry)) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function closePolygonRings(array $rings): array
    {
        return array_map(function (array $ring) {
            if (count($ring) >= 3) {
                $first = $ring[0];
                $last = $ring[count($ring) - 1];
                if ($first[0] !== $last[0] || $first[1] !== $last[1]) {
                    $ring[] = $first;
                }
            }
            return $ring;
        }, $rings);
    }

    private function validateCoordinatesBounds(array $geometry): void
    {
        $points = [];
        $this->collectCoordinatePairs($geometry['coordinates'] ?? [], $points);

        foreach ($points as $pair) {
            if (!is_array($pair) || count($pair) < 2) {
                throw new InvalidArgumentException('Coordinate tuple must be [longitude, latitude].');
            }
            $lng = (float) $pair[0];
            $lat = (float) $pair[1];
            if ($lng < -180 || $lng > 180 || $lat < -90 || $lat > 90) {
                throw new InvalidArgumentException("Coordinates out of WGS84 bounds: [{$lng}, {$lat}].");
            }
        }
    }

    private function collectCoordinatePairs(array $node, array &$out): void
    {
        if (isset($node[0], $node[1]) && is_numeric($node[0]) && is_numeric($node[1])) {
            $out[] = [(float) $node[0], (float) $node[1]];
            return;
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $this->collectCoordinatePairs($child, $out);
            }
        }
    }

    private function sphericalRingAreaSqKm(array $ring): float
    {
        $n = count($ring);
        if ($n < 3) {
            return 0.0;
        }

        $area = 0.0;
        for ($i = 0; $i < $n - 1; $i++) {
            $p1 = $ring[$i];
            $p2 = $ring[$i + 1];
            $area += deg2rad((float) $p2[0] - (float) $p1[0])
                * (2 + sin(deg2rad((float) $p1[1])) + sin(deg2rad((float) $p2[1])));
        }
        $area = abs($area * (self::EARTH_RADIUS_KM ** 2) / 2.0);

        return $area;
    }

    private function pointInPolygonRings(float $x, float $y, array $rings): bool
    {
        if (empty($rings[0]) || !$this->pointInRing($x, $y, $rings[0])) {
            return false;
        }

        // Subtract holes
        for ($i = 1, $n = count($rings); $i < $n; $i++) {
            if ($this->pointInRing($x, $y, $rings[$i])) {
                return false;
            }
        }

        return true;
    }

    private function pointInRing(float $x, float $y, array $ring): bool
    {
        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $xi = (float) $ring[$i][0];
            $yi = (float) $ring[$i][1];
            $xj = (float) $ring[$j][0];
            $yj = (float) $ring[$j][1];

            $intersect = (($yi > $y) !== ($yj > $y))
                && ($x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1e-12) + $xi);
            if ($intersect) {
                $inside = !$inside;
            }
        }

        return $inside;
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float} [minLng, minLat, maxLng, maxLat]
     */
    public function extractBoundingBox(array $geometry): array
    {
        $points = [];
        $this->collectCoordinatePairs($geometry['coordinates'] ?? [], $points);
        if (empty($points)) {
            return [0.0, 0.0, 0.0, 0.0];
        }

        $minLng = $maxLng = (float) $points[0][0];
        $minLat = $maxLat = (float) $points[0][1];
        foreach ($points as [$lng, $lat]) {
            $minLng = min($minLng, $lng);
            $maxLng = max($maxLng, $lng);
            $minLat = min($minLat, $lat);
            $maxLat = max($maxLat, $lat);
        }

        return [$minLng, $minLat, $maxLng, $maxLat];
    }

    private function bboxesOverlapStrictly(array $a, array $b): bool
    {
        return $a[0] < $b[2] && $a[2] > $b[0] && $a[1] < $b[3] && $a[3] > $b[1];
    }

    private function ringHasSelfIntersection(array $ring): bool
    {
        $edges = count($ring) - 1;
        if ($edges < 4) {
            return false;
        }

        for ($i = 0; $i < $edges; $i++) {
            for ($j = $i + 2; $j < $edges; $j++) {
                if ($i === 0 && $j === $edges - 1) {
                    continue;
                }
                if ($this->segmentsIntersectProperly($ring[$i], $ring[$i + 1], $ring[$j], $ring[$j + 1])) {
                    return true;
                }
            }
        }

        return false;
    }

    private function segmentsIntersectProperly(array $p1, array $p2, array $q1, array $q2): bool
    {
        $ccw = fn (array $a, array $b, array $c): float =>
            ((float) $b[0] - (float) $a[0]) * ((float) $c[1] - (float) $a[1])
            - ((float) $b[1] - (float) $a[1]) * ((float) $c[0] - (float) $a[0]);

        $d1 = $ccw($p1, $p2, $q1);
        $d2 = $ccw($p1, $p2, $q2);
        $d3 = $ccw($q1, $q2, $p1);
        $d4 = $ccw($q1, $q2, $p2);

        return (($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0))
            && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0));
    }
}
