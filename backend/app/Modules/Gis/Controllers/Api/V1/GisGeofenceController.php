<?php

namespace App\Modules\Gis\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Core\Models\AuditLog;
use App\Modules\Gis\Models\Geofence;
use App\Modules\Gis\Requests\StoreGeofenceRequest;
use App\Modules\Gis\Resources\GeofenceResource;
use App\Modules\Gis\Services\PostGisGeometryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class GisGeofenceController extends Controller
{
    public function __construct(
        protected PostGisGeometryService $geometryService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Geofence::class);

        $query = Geofence::query()
            ->inJurisdiction($request->user())
            ->with('administrativeUnit');

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $items = $query->orderByDesc('created_at')->paginate((int) $request->query('per_page', 25));

        return response()->json([
            'success' => true,
            'data' => GeofenceResource::collection($items->items()),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function store(StoreGeofenceRequest $request): JsonResponse
    {
        Gate::authorize('manageGeofences', Geofence::class);

        $data = $request->validated();
        $user = $request->user();

        $normalizedGeom = !empty($data['geometry_geojson'])
            ? $this->geometryService->normalizeGeometry($data['geometry_geojson'])
            : null;

        $geomType = strtoupper($data['geometry_type'] ?? ($normalizedGeom ? $normalizedGeom['type'] : 'CIRCLE'));
        $centroid = $normalizedGeom
            ? $this->geometryService->extractCentroid($normalizedGeom)
            : ['lat' => $data['center_lat'] ?? null, 'lng' => $data['center_lng'] ?? null];

        $areaSqKm = null;
        if ($normalizedGeom && in_array($normalizedGeom['type'], ['Polygon', 'MultiPolygon'], true)) {
            $areaSqKm = $this->geometryService->calculatePolygonAreaSqKm($normalizedGeom);
        } elseif (!empty($data['radius_meters'])) {
            $radiusKm = ((float) $data['radius_meters']) / 1000.0;
            $areaSqKm = round(M_PI * ($radiusKm ** 2), 4);
        }

        $adminUnitId = $data['administrative_unit_id'] ?? $user->getAdministrativeScope()['administrative_unit_id'] ?? null;

        $geofence = DB::transaction(function () use ($data, $geomType, $centroid, $normalizedGeom, $areaSqKm, $adminUnitId, $user) {
            $fence = Geofence::create([
                'fence_code' => $data['fence_code'] ?? ('GF-' . strtoupper(Str::random(7))),
                'name_en' => $data['name_en'],
                'name_bn' => $data['name_bn'] ?? null,
                'fence_type' => strtoupper($data['fence_type']),
                'geometry_type' => $geomType,
                'administrative_unit_id' => $adminUnitId,
                'disaster_event_id' => $data['disaster_event_id'] ?? null,
                'center_lat' => $data['center_lat'] ?? $centroid['lat'],
                'center_lng' => $data['center_lng'] ?? $centroid['lng'],
                'radius_meters' => $data['radius_meters'] ?? null,
                'geometry_geojson' => $normalizedGeom,
                'area_sq_km' => $areaSqKm,
                'severity_level' => strtoupper($data['severity_level'] ?? 'WARNING'),
                'alert_on_entry' => $data['alert_on_entry'] ?? true,
                'alert_on_exit' => $data['alert_on_exit'] ?? false,
                'is_active' => $data['is_active'] ?? true,
                'description' => $data['description'] ?? null,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $this->geometryService->syncGeofenceGeometry($fence);

            AuditLog::log(
                'gis.geofence.created',
                Geofence::class,
                $fence->id,
                null,
                [
                    'fence_code' => $fence->fence_code,
                    'fence_type' => $fence->fence_type,
                    'area_sq_km' => $fence->area_sq_km,
                ],
                $user,
                $fence->administrative_unit_id,
                ['module' => 'gis']
            );

            return $fence;
        });

        $geofence->load('administrativeUnit');
        Cache::increment('gis:cache_version');

        return response()->json([
            'success' => true,
            'message' => 'Geo-fence perimeter configured successfully.',
            'data' => new GeofenceResource($geofence),
        ], 201);
    }

    public function checkPoint(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Geofence::class);

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];

        $fences = Geofence::query()
            ->inJurisdiction($request->user())
            ->where('is_active', true)
            ->get();

        $results = [];
        foreach ($fences as $fence) {
            $eval = $this->geometryService->evaluateGeofencePoint($fence, $lat, $lng);
            $results[] = [
                'geofence_id' => $fence->id,
                'fence_code' => $fence->fence_code,
                'name_en' => $fence->name_en,
                'name_bn' => $fence->name_bn,
                'fence_type' => $fence->fence_type,
                'severity_level' => $fence->severity_level,
                'inside' => $eval['inside'],
                'distance_to_center_km' => $eval['distance_to_center_km'],
                'breach_alert_triggered' => $eval['inside'] && $fence->alert_on_entry,
            ];
        }

        $triggered = array_values(array_filter($results, fn ($r) => $r['inside']));

        return response()->json([
            'success' => true,
            'data' => [
                'point' => ['latitude' => $lat, 'longitude' => $lng],
                'evaluated_count' => count($results),
                'inside_count' => count($triggered),
                'inside_geofences' => $triggered,
                'evaluations' => $results,
            ],
        ]);
    }

    public function destroy(Request $request, Geofence $geofence): JsonResponse
    {
        Gate::authorize('delete', $geofence);
        $geofence->delete();
        Cache::increment('gis:cache_version');

        AuditLog::log(
            'gis.geofence.deleted',
            Geofence::class,
            $geofence->id,
            ['fence_code' => $geofence->fence_code],
            null,
            $request->user(),
            $geofence->administrative_unit_id,
            ['module' => 'gis', 'severity' => 'WARNING']
        );

        return response()->json([
            'success' => true,
            'message' => 'Geo-fence removed successfully.',
        ]);
    }
}
