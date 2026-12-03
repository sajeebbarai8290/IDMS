<?php

namespace App\Modules\Gis\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Gis\Models\SpatialLayer;
use App\Modules\Gis\Services\GisLayerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class GisLayerController extends Controller
{
    public function __construct(
        protected GisLayerService $layerService
    ) {
    }

    public function features(Request $request, string $layerCode): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        if ($layerCode === 'beneficiaries') {
            Gate::authorize('viewBeneficiaries', SpatialLayer::class);
        }

        $filters = $request->only([
            'division_id',
            'district_id',
            'upazila_id',
            'union_id',
            'administrative_unit_id',
            'tier_level',
            'disaster_event_id',
            'disaster_category',
            'damage_category_id',
            'organization_id',
            'severity_level',
            'lifecycle_phase',
            'date_from',
            'date_to',
            'feature_category',
            'geometry_type',
            'fence_type',
            'include_inactive',
            'bbox',
            'lat',
            'lng',
            'radius_km',
            'polygon',
            'per_page',
            'page',
        ]);

        $collection = $this->layerService->getLayerFeatures($request->user(), $layerCode, $filters);

        return response()->json([
            'success' => true,
            'data' => $collection,
        ]);
    }

    public function heatmap(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        $source = (string) $request->query('source', 'disasters');
        if ($source === 'beneficiaries') {
            Gate::authorize('viewBeneficiaries', SpatialLayer::class);
        }

        $filters = $request->only([
            'division_id',
            'district_id',
            'upazila_id',
            'union_id',
            'administrative_unit_id',
            'disaster_event_id',
            'severity_level',
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->layerService->getHeatmapData($request->user(), $source, $filters),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        $q = (string) $request->query('q', '');
        $results = $this->layerService->searchMap($request->user(), $q, $request->all());

        return response()->json([
            'success' => true,
            'data' => $results,
        ]);
    }
}
