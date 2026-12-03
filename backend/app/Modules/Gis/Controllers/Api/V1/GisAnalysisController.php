<?php

namespace App\Modules\Gis\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Gis\Models\SpatialLayer;
use App\Modules\Gis\Requests\MeasureGeometryRequest;
use App\Modules\Gis\Services\GisAnalyticsService;
use App\Modules\Gis\Services\GisLayerService;
use App\Modules\Gis\Services\PostGisGeometryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class GisAnalysisController extends Controller
{
    public function __construct(
        protected PostGisGeometryService $geometryService,
        protected GisLayerService $layerService,
        protected GisAnalyticsService $analyticsService
    ) {
    }

    public function measure(MeasureGeometryRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        $result = $this->geometryService->measure($request->validated());

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function nearest(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'target' => ['nullable', 'string', 'in:warehouses,distribution_points,disasters'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        $data = $this->layerService->findNearestAndEvaluateGeofences(
            $request->user(),
            (float) $validated['latitude'],
            (float) $validated['longitude'],
            $validated['target'] ?? 'warehouses',
            (int) ($validated['limit'] ?? 5)
        );

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function administrativeSummary(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        $data = $this->analyticsService->getAdministrativeSummary(
            $request->user(),
            $request->only(['tier_level', 'division_id', 'district_id', 'upazila_id', 'date_from', 'date_to'])
        );

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function beneficiaryDensity(Request $request): JsonResponse
    {
        Gate::authorize('viewBeneficiaries', SpatialLayer::class);

        $data = $this->analyticsService->getBeneficiaryDensityGeoJson($request->user(), $request->all());

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function warehouseDisasterDistances(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        $validated = $request->validate([
            'disaster_event_id' => ['nullable', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        $data = $this->analyticsService->getWarehouseToDisasterDistances(
            $request->user(),
            $validated['disaster_event_id'] ?? null,
            (int) ($validated['limit'] ?? 10)
        );

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function intersections(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        $validated = $request->validate([
            'geometry' => ['required', 'array'],
            'geometry.type' => ['required', 'string', 'in:Polygon,MultiPolygon'],
            'geometry.coordinates' => ['required', 'array'],
        ]);

        $data = $this->analyticsService->findSpatialIntersections($request->user(), $validated['geometry']);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
