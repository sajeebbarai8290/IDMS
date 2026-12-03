<?php

namespace App\Modules\Reporting\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Models\SituationReport;
use App\Modules\Reporting\Requests\GenerateSitrepRequest;
use App\Modules\Reporting\Resources\SituationReportResource;
use App\Modules\Reporting\Services\SitrepService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SitrepController extends Controller
{
    public function __construct(
        protected SitrepService $sitrepService
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewSitreps', SituationReport::class);

        $paginated = $this->sitrepService->listSitreps(
            $request->user(),
            $request->only(['period_type', 'disaster_event_id', 'administrative_unit_id', 'per_page'])
        );

        return response()->json([
            'success' => true,
            'data' => SituationReportResource::collection($paginated->items()),
            'meta' => [
                'pagination' => [
                    'total' => $paginated->total(),
                    'per_page' => $paginated->perPage(),
                    'current_page' => $paginated->currentPage(),
                    'last_page' => $paginated->lastPage(),
                ],
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function generate(GenerateSitrepRequest $request): JsonResponse
    {
        $sitrep = $this->sitrepService->generateSitrep($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Situation report compiled successfully.',
            'data' => new SituationReportResource($sitrep),
            'timestamp' => now()->toIso8601String(),
        ], 201);
    }

    public function show(SituationReport $sitrep): JsonResponse
    {
        Gate::authorize('viewSitrep', $sitrep);

        return response()->json([
            'success' => true,
            'data' => new SituationReportResource($sitrep->load(['disasterEvent', 'administrativeUnit', 'generator'])),
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
