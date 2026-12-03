<?php

namespace App\Modules\Ai\Controllers\Api\V1;

use App\Core\Models\AdministrativeUnit;
use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiConfiguration;
use App\Modules\Ai\Models\AiDecisionSnapshot;
use App\Modules\Ai\Models\AiGeneratedReport;
use App\Modules\Ai\Resources\AiDecisionSnapshotResource;
use App\Modules\Ai\Services\AiDataAnalysisService;
use App\Modules\Ai\Services\AiPredictiveAnalyticsService;
use App\Modules\Ai\Services\AiProviderManager;
use App\Modules\Reporting\Services\ReportingScopeAndFilterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AiDashboardController extends Controller
{
    public function __construct(
        protected AiDataAnalysisService $analysisService,
        protected AiPredictiveAnalyticsService $predictiveService,
        protected AiProviderManager $providerManager,
        protected ReportingScopeAndFilterService $scopeFilter
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        Gate::authorize('viewInsights', AiGeneratedReport::class);

        $actor = $request->user();
        $filters = $this->extractFilters($request);

        try {
            $config = $this->providerManager->getConfiguration();
            $provider = $this->providerManager->resolveProvider($config);
            $analysis = $this->analysisService->analyze($actor, $filters);
            $predictions = $this->predictiveService->forecast($actor, $filters, (bool) $request->boolean('persist_snapshots', false));
        } catch (AiProviderException $e) {
            return response()->json([
                'success' => false,
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'timestamp' => now()->toIso8601String(),
            ], $e->httpStatus);
        }

        $pendingReportsCount = AiGeneratedReport::query()
            ->whereIn('status', [AiGeneratedReport::STATUS_DRAFT_ADVISORY, AiGeneratedReport::STATUS_UNDER_REVIEW])
            ->count();

        $pendingSnapshotsCount = AiDecisionSnapshot::query()
            ->where('review_status', AiDecisionSnapshot::REVIEW_PENDING)
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'governance' => [
                    'autonomous_decision_allowed' => false,
                    'advisory_status' => 'DRAFT_ADVISORY',
                    'human_authorization_required' => true,
                    'pii_stripped' => true,
                    'data_residency_policy' => $config->data_residency_policy,
                    'pending_report_approvals' => $pendingReportsCount,
                    'pending_snapshot_reviews' => $pendingSnapshotsCount,
                ],
                'provider' => $provider->healthCheck(),
                'scope' => $analysis['scope'],
                'reporting_period' => $analysis['reporting_period'],
                'trends_and_analysis' => [
                    'disaster_trends' => $analysis['disaster_trends'],
                    'relief_requirement_changes' => $analysis['relief_requirement_changes'],
                    'damage_patterns' => $analysis['damage_patterns'],
                    'resource_availability' => $analysis['resource_availability'],
                    'unusual_patterns' => $analysis['unusual_patterns'],
                ],
                'data_quality_warnings' => $analysis['data_quality_warnings'],
                'predictions' => [
                    'disaster_risk_indicators' => $predictions['disaster_risk_indicators'],
                    'affected_population_estimates' => $predictions['affected_population_estimates'],
                    'relief_demand_forecast' => $predictions['relief_demand_forecast'],
                    'resource_requirement_forecast' => $predictions['resource_requirement_forecast'],
                    'inventory_shortage_forecast' => $predictions['inventory_shortage_forecast'],
                    'project_delay_risk' => $predictions['project_delay_risk'],
                ],
                'suggested_further_assessments' => $predictions['suggested_further_assessments'],
                'suggested_resource_planning' => $predictions['suggested_resource_planning'],
                'transparency' => [
                    'data_sources' => array_values(array_unique(array_merge($analysis['data_sources'], $predictions['data_sources']))),
                    'assumptions' => $predictions['assumptions'],
                    'limitations_en' => $predictions['limitations_en'],
                    'limitations_bn' => $predictions['limitations_bn'],
                    'model_name' => $provider->getModelName(),
                    'model_version' => $provider->getModelVersion(),
                ],
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function analysis(Request $request): JsonResponse
    {
        Gate::authorize('viewInsights', AiGeneratedReport::class);

        try {
            $data = $this->analysisService->analyze($request->user(), $this->extractFilters($request));
        } catch (AiProviderException $e) {
            return response()->json([
                'success' => false,
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'timestamp' => now()->toIso8601String(),
            ], $e->httpStatus);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function predictions(Request $request): JsonResponse
    {
        Gate::authorize('viewInsights', AiGeneratedReport::class);

        try {
            $data = $this->predictiveService->forecast(
                $request->user(),
                $this->extractFilters($request),
                (bool) $request->boolean('persist_snapshots', false)
            );
        } catch (AiProviderException $e) {
            return response()->json([
                'success' => false,
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'timestamp' => now()->toIso8601String(),
            ], $e->httpStatus);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function snapshots(Request $request): JsonResponse
    {
        Gate::authorize('viewInsights', AiGeneratedReport::class);

        $actor = $request->user();
        $context = $this->scopeFilter->resolveContext($actor, []);
        $query = AiDecisionSnapshot::query()->orderByDesc('created_at');

        if (!$context['is_national']) {
            $unitIds = AdministrativeUnit::query()
                ->where(function ($q) use ($context) {
                    foreach ($context['accessible_paths'] as $p) {
                        $norm = rtrim((string) $p, '/') . '/';
                        $q->orWhere('ancestry_path', 'like', $norm . '%');
                    }
                })
                ->pluck('id');
            $query->whereIn('administrative_unit_id', $unitIds);
        }

        if ($request->filled('review_status')) {
            $query->where('review_status', strtoupper((string) $request->query('review_status')));
        }

        $items = $query->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => AiDecisionSnapshotResource::collection($items->items()),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'total' => $items->total(),
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function acknowledgeSnapshot(Request $request, AiDecisionSnapshot $snapshot): JsonResponse
    {
        Gate::authorize('acknowledgeSnapshot', $snapshot);

        $validated = $request->validate([
            'review_status' => ['required', 'string', Rule::in([
                AiDecisionSnapshot::REVIEW_ACKNOWLEDGED,
                AiDecisionSnapshot::REVIEW_ACTION_PLANNED,
                AiDecisionSnapshot::REVIEW_DISMISSED,
            ])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->predictiveService->acknowledgeSnapshot(
            $request->user(),
            $snapshot,
            $validated['review_status'],
            $validated['notes'] ?? null
        );

        return response()->json([
            'success' => true,
            'data' => new AiDecisionSnapshotResource($updated),
            'message' => 'AI advisory snapshot status updated by authorized officer.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    protected function extractFilters(Request $request): array
    {
        return $request->only([
            'administrative_unit_id',
            'division_id',
            'district_id',
            'upazila_id',
            'union_id',
            'organization_id',
            'disaster_event_id',
            'disaster_category',
            'time_granularity',
            'date_from',
            'date_to',
        ]);
    }
}
