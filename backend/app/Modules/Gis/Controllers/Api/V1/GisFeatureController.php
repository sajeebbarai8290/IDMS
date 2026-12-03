<?php

namespace App\Modules\Gis\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Core\Models\AuditLog;
use App\Modules\Gis\Models\SpatialFeature;
use App\Modules\Gis\Requests\StoreSpatialFeatureRequest;
use App\Modules\Gis\Resources\SpatialFeatureResource;
use App\Modules\Gis\Services\PostGisGeometryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class GisFeatureController extends Controller
{
    public function __construct(
        protected PostGisGeometryService $geometryService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialFeature::class);

        $query = SpatialFeature::query()
            ->inJurisdiction($request->user())
            ->with('administrativeUnit');

        if ($cat = $request->query('feature_category')) {
            $query->where('feature_category', strtoupper((string) $cat));
        }
        if ($geomType = $request->query('geometry_type')) {
            $query->where('geometry_type', strtoupper((string) $geomType));
        }
        if ($status = $request->query('status')) {
            $query->where('status', strtoupper((string) $status));
        }

        $items = $query->orderByDesc('created_at')->paginate((int) $request->query('per_page', 25));

        return response()->json([
            'success' => true,
            'data' => SpatialFeatureResource::collection($items->items()),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function store(StoreSpatialFeatureRequest $request): JsonResponse
    {
        Gate::authorize('manageFeatures', SpatialFeature::class);

        $data = $request->validated();
        $user = $request->user();

        $geometryInput = $data['geometry_geojson'] ?? [
            'type' => 'Point',
            'coordinates' => [(float) $data['longitude'], (float) $data['latitude']],
        ];
        $normalized = $this->geometryService->normalizeGeometry($geometryInput);
        $centroid = $this->geometryService->extractCentroid($normalized);
        $geomTypeUpper = strtoupper($normalized['type']);

        $adminUnitId = $data['administrative_unit_id'] ?? $user->getAdministrativeScope()['administrative_unit_id'] ?? null;

        $feature = DB::transaction(function () use ($data, $normalized, $centroid, $geomTypeUpper, $adminUnitId, $user) {
            $feature = SpatialFeature::create([
                'feature_code' => $data['feature_code'] ?? ('GIS-' . strtoupper(Str::random(7))),
                'feature_category' => strtoupper($data['feature_category']),
                'geometry_type' => $data['geometry_type'] ?? $geomTypeUpper,
                'title_en' => $data['title_en'],
                'title_bn' => $data['title_bn'] ?? null,
                'description' => $data['description'] ?? null,
                'administrative_unit_id' => $adminUnitId,
                'disaster_event_id' => $data['disaster_event_id'] ?? null,
                'entity_type' => $data['entity_type'] ?? null,
                'entity_id' => $data['entity_id'] ?? null,
                'latitude' => $data['latitude'] ?? $centroid['lat'],
                'longitude' => $data['longitude'] ?? $centroid['lng'],
                'geometry_geojson' => $normalized,
                'area_sq_km' => in_array($normalized['type'], ['Polygon', 'MultiPolygon'], true)
                    ? $this->geometryService->calculatePolygonAreaSqKm($normalized)
                    : null,
                'length_km' => in_array($normalized['type'], ['LineString', 'MultiLineString'], true)
                    ? $this->geometryService->calculateLineLengthKm($normalized)
                    : null,
                'severity_level' => strtoupper($data['severity_level'] ?? 'MODERATE'),
                'status' => strtoupper($data['status'] ?? 'ACTIVE'),
                'properties' => $data['properties'] ?? [],
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $this->geometryService->syncSpatialFeatureGeometry($feature);

            AuditLog::log(
                'gis.feature.created',
                SpatialFeature::class,
                $feature->id,
                null,
                [
                    'feature_code' => $feature->feature_code,
                    'geometry_type' => $feature->geometry_type,
                    'category' => $feature->feature_category,
                ],
                $user,
                $feature->administrative_unit_id,
                ['module' => 'gis']
            );

            return $feature;
        });

        $feature->load('administrativeUnit');
        Cache::increment('gis:cache_version');

        return response()->json([
            'success' => true,
            'message' => 'Spatial feature created and geo-tagged successfully.',
            'data' => new SpatialFeatureResource($feature),
        ], 201);
    }

    public function show(SpatialFeature $spatialFeature): JsonResponse
    {
        Gate::authorize('view', $spatialFeature);
        $spatialFeature->load('administrativeUnit');

        return response()->json([
            'success' => true,
            'data' => new SpatialFeatureResource($spatialFeature),
        ]);
    }

    public function update(StoreSpatialFeatureRequest $request, SpatialFeature $spatialFeature): JsonResponse
    {
        Gate::authorize('update', $spatialFeature);

        $data = $request->validated();
        $user = $request->user();
        $oldValues = $spatialFeature->only(['title_en', 'severity_level', 'status', 'geometry_type']);

        $geometryInput = $data['geometry_geojson'] ?? $spatialFeature->geometry_geojson;
        $normalized = $this->geometryService->normalizeGeometry($geometryInput);
        $centroid = $this->geometryService->extractCentroid($normalized);

        DB::transaction(function () use ($spatialFeature, $data, $normalized, $centroid, $user, $oldValues) {
            $spatialFeature->update([
                'feature_category' => strtoupper($data['feature_category']),
                'geometry_type' => $data['geometry_type'] ?? strtoupper($normalized['type']),
                'title_en' => $data['title_en'],
                'title_bn' => $data['title_bn'] ?? $spatialFeature->title_bn,
                'description' => $data['description'] ?? $spatialFeature->description,
                'disaster_event_id' => $data['disaster_event_id'] ?? $spatialFeature->disaster_event_id,
                'latitude' => $data['latitude'] ?? $centroid['lat'],
                'longitude' => $data['longitude'] ?? $centroid['lng'],
                'geometry_geojson' => $normalized,
                'area_sq_km' => in_array($normalized['type'], ['Polygon', 'MultiPolygon'], true)
                    ? $this->geometryService->calculatePolygonAreaSqKm($normalized)
                    : null,
                'length_km' => in_array($normalized['type'], ['LineString', 'MultiLineString'], true)
                    ? $this->geometryService->calculateLineLengthKm($normalized)
                    : null,
                'severity_level' => strtoupper($data['severity_level'] ?? $spatialFeature->severity_level),
                'status' => strtoupper($data['status'] ?? $spatialFeature->status),
                'properties' => $data['properties'] ?? $spatialFeature->properties,
                'updated_by' => $user->id,
            ]);

            $this->geometryService->syncSpatialFeatureGeometry($spatialFeature);

            AuditLog::log(
                'gis.feature.updated',
                SpatialFeature::class,
                $spatialFeature->id,
                $oldValues,
                $spatialFeature->only(['title_en', 'severity_level', 'status', 'geometry_type']),
                $user,
                $spatialFeature->administrative_unit_id,
                ['module' => 'gis']
            );
        });

        $spatialFeature->load('administrativeUnit');
        Cache::increment('gis:cache_version');

        return response()->json([
            'success' => true,
            'message' => 'Spatial feature updated successfully.',
            'data' => new SpatialFeatureResource($spatialFeature),
        ]);
    }

    public function destroy(Request $request, SpatialFeature $spatialFeature): JsonResponse
    {
        Gate::authorize('delete', $spatialFeature);

        $user = $request->user();
        $spatialFeature->delete();
        Cache::increment('gis:cache_version');

        AuditLog::log(
            'gis.feature.deleted',
            SpatialFeature::class,
            $spatialFeature->id,
            ['feature_code' => $spatialFeature->feature_code],
            null,
            $user,
            $spatialFeature->administrative_unit_id,
            ['module' => 'gis', 'severity' => 'WARNING']
        );

        return response()->json([
            'success' => true,
            'message' => 'Spatial feature archived successfully.',
        ]);
    }
}
