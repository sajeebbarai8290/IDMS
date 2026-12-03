<?php

namespace App\Modules\Gis\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Gis\Models\BoundaryImportHistory;
use App\Modules\Gis\Models\SpatialLayer;
use App\Modules\Gis\Requests\ImportBoundariesRequest;
use App\Modules\Gis\Services\BoundaryImportService;
use App\Modules\Gis\Services\GeoServerService;
use App\Modules\Gis\Services\GisLayerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class GisDashboardController extends Controller
{
    public function __construct(
        protected GisLayerService $layerService,
        protected GeoServerService $geoServerService,
        protected BoundaryImportService $boundaryImportService
    ) {
    }

    public function summary(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        return response()->json([
            'success' => true,
            'data' => $this->layerService->getDashboardSummary($request->user()),
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        return response()->json([
            'success' => true,
            'data' => [
                'geoserver_health' => $this->geoServerService->checkHealth(),
                'workspace_config' => $this->geoServerService->getWorkspaceConfig($request->user()),
            ],
        ]);
    }

    public function importBoundaries(ImportBoundariesRequest $request): JsonResponse
    {
        Gate::authorize('importBoundaries', SpatialLayer::class);

        $validated = $request->validated();
        $result = $this->boundaryImportService->importFeatureCollection(
            $validated['feature_collection'],
            collect($validated)->except('feature_collection')->all(),
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Official administrative boundaries imported successfully.',
            'data' => $result,
        ]);
    }

    public function boundaryHistory(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        $history = BoundaryImportHistory::query()
            ->with(['administrativeUnit:id,code,name_en,name_bn,tier_level', 'datasetSource:id,dataset_code,publisher,version,crs,publication_date'])
            ->orderByDesc('created_at')
            ->paginate((int) $request->query('per_page', 25));

        return response()->json([
            'success' => true,
            'data' => $history->items(),
            'meta' => [
                'current_page' => $history->currentPage(),
                'last_page' => $history->lastPage(),
                'total' => $history->total(),
            ],
        ]);
    }
}
