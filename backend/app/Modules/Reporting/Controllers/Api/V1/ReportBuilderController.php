<?php

namespace App\Modules\Reporting\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Models\ReportConfiguration;
use App\Modules\Reporting\Requests\ReportPreviewRequest;
use App\Modules\Reporting\Requests\StoreReportConfigurationRequest;
use App\Modules\Reporting\Resources\ReportConfigurationResource;
use App\Modules\Reporting\Services\ReportBuilderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportBuilderController extends Controller
{
    public function __construct(
        protected ReportBuilderService $builderService
    ) {}

    public function schema(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        return response()->json([
            'success' => true,
            'data' => [
                'report_types' => $this->builderService->getSchemaCatalog($request->user()),
                'time_granularities' => ReportConfiguration::TIME_GRANULARITIES,
                'chart_types' => ReportConfiguration::CHART_TYPES,
                'visibilities' => ReportConfiguration::VISIBILITIES,
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function preview(ReportPreviewRequest $request): JsonResponse
    {
        $result = $this->builderService->executeReport($request->user(), $request->validated(), true);

        return response()->json([
            'success' => true,
            'data' => $result,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        $configs = $this->builderService->listConfigurations(
            $request->user(),
            $request->only(['report_type', 'search'])
        );

        return response()->json([
            'success' => true,
            'data' => ReportConfigurationResource::collection($configs),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function store(StoreReportConfigurationRequest $request): JsonResponse
    {
        $config = $this->builderService->saveConfiguration($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Report configuration saved successfully.',
            'data' => new ReportConfigurationResource($config),
            'timestamp' => now()->toIso8601String(),
        ], 201);
    }

    public function show(ReportConfiguration $configuration): JsonResponse
    {
        Gate::authorize('viewConfiguration', $configuration);

        return response()->json([
            'success' => true,
            'data' => new ReportConfigurationResource($configuration->load(['administrativeUnit', 'organization', 'owner'])),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function update(StoreReportConfigurationRequest $request, ReportConfiguration $configuration): JsonResponse
    {
        Gate::authorize('manageConfiguration', $configuration);

        $updated = $this->builderService->updateConfiguration($request->user(), $configuration, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Report configuration updated successfully.',
            'data' => new ReportConfigurationResource($updated),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function destroy(Request $request, ReportConfiguration $configuration): JsonResponse
    {
        Gate::authorize('manageConfiguration', $configuration);

        $this->builderService->deleteConfiguration($request->user(), $configuration);

        return response()->json([
            'success' => true,
            'message' => 'Report configuration archived successfully.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
