<?php

namespace Tests\Unit\Gis;

use App\Modules\Gis\Models\Geofence;
use App\Modules\Gis\Services\PostGisGeometryService;
use InvalidArgumentException;
use Tests\TestCase;

class PostGisGeometryAndGeofenceTest extends TestCase
{
    private PostGisGeometryService $geometry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->geometry = new PostGisGeometryService();
    }

    public function test_normalizes_polygon_ring_closure_and_extracts_centroid(): void
    {
        $unclosedPolygon = [
            'type' => 'Polygon',
            'coordinates' => [[
                [90.35, 23.75],
                [90.40, 23.75],
                [90.40, 23.80],
                [90.35, 23.80],
            ]],
        ];

        $normalized = $this->geometry->normalizeGeometry($unclosedPolygon);
        $ring = $normalized['coordinates'][0];

        $this->assertCount(5, $ring);
        $this->assertSame($ring[0], $ring[4]);

        $centroid = $this->geometry->extractCentroid($normalized);
        $this->assertGreaterThan(23.74, $centroid['lat']);
        $this->assertLessThan(23.81, $centroid['lat']);
        $this->assertGreaterThan(90.34, $centroid['lng']);
        $this->assertLessThan(90.41, $centroid['lng']);
    }

    public function test_rejects_out_of_bounds_coordinates(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->geometry->normalizeGeometry([
            'type' => 'Point',
            'coordinates' => [210.0, 23.75],
        ]);
    }

    public function test_calculates_linestring_length_and_polygon_area(): void
    {
        $line = [
            'type' => 'LineString',
            'coordinates' => [
                [90.3563, 23.6850],
                [89.5403, 22.8456], // Dhaka area to Khulna area (~125 km geodesic)
            ],
        ];

        $lengthKm = $this->geometry->calculateLineLengthKm($line);
        $this->assertGreaterThan(110.0, $lengthKm);
        $this->assertLessThan(145.0, $lengthKm);

        $squarePoly = [
            'type' => 'Polygon',
            'coordinates' => [[
                [90.00, 23.00],
                [90.01, 23.00],
                [90.01, 23.01],
                [90.00, 23.01],
                [90.00, 23.00],
            ]],
        ];

        $areaSqKm = $this->geometry->calculatePolygonAreaSqKm($squarePoly);
        $this->assertGreaterThan(0.9, $areaSqKm);
        $this->assertLessThan(1.4, $areaSqKm);
    }

    public function test_evaluates_polygon_and_circle_geofence_containment(): void
    {
        $polyFence = new Geofence([
            'geometry_type' => 'POLYGON',
            'geometry_geojson' => [
                'type' => 'Polygon',
                'coordinates' => [[
                    [89.50, 22.50],
                    [89.55, 22.50],
                    [89.55, 22.55],
                    [89.50, 22.55],
                    [89.50, 22.50],
                ]],
            ],
        ]);

        $inside = $this->geometry->evaluateGeofencePoint($polyFence, 22.525, 89.525);
        $outside = $this->geometry->evaluateGeofencePoint($polyFence, 22.600, 89.600);
        $this->assertTrue($inside['inside']);
        $this->assertFalse($outside['inside']);

        $circleFence = new Geofence([
            'geometry_type' => 'CIRCLE',
            'center_lat' => 23.8103,
            'center_lng' => 90.4125,
            'radius_meters' => 2000,
        ]);

        $insideCircle = $this->geometry->evaluateGeofencePoint($circleFence, 23.8150, 90.4150);
        $outsideCircle = $this->geometry->evaluateGeofencePoint($circleFence, 23.9000, 90.5000);
        $this->assertTrue($insideCircle['inside']);
        $this->assertFalse($outsideCircle['inside']);
    }

    public function test_spatial_filters_bbox_and_radius(): void
    {
        $features = [
            [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [89.5275, 22.5625]],
                'properties' => ['id' => 'khulna-dacope'],
            ],
            [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [90.4125, 23.8103]],
                'properties' => ['id' => 'dhaka'],
            ],
        ];

        $bboxFiltered = $this->geometry->filterGeoJsonFeatures($features, '89.40,22.40,89.70,22.70');
        $this->assertCount(1, $bboxFiltered);
        $this->assertSame('khulna-dacope', $bboxFiltered[0]['properties']['id']);

        $radiusFiltered = $this->geometry->filterGeoJsonFeatures($features, null, [
            'lat' => 23.8103,
            'lng' => 90.4125,
            'radius_km' => 10,
        ]);
        $this->assertCount(1, $radiusFiltered);
        $this->assertSame('dhaka', $radiusFiltered[0]['properties']['id']);
    }

    public function test_topology_validation_rejects_bowtie_self_intersection(): void
    {
        $bowtie = [
            'type' => 'Polygon',
            'coordinates' => [[
                [90.00, 23.00],
                [90.10, 23.10],
                [90.10, 23.00],
                [90.00, 23.10],
                [90.00, 23.00],
            ]],
        ];

        $res = $this->geometry->validatePolygonTopology($bowtie);
        $this->assertFalse($res['valid']);
        $this->assertStringContainsString('self-intersection', strtolower((string) $res['reason']));
    }
}
