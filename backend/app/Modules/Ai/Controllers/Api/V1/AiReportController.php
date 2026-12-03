<?php

namespace App\Modules\Ai\Controllers\Api\V1;

use App\Core\Models\AdministrativeUnit;
use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiGeneratedReport;
use App\Modules\Ai\Requests\GenerateAiReportRequest;
use App\Modules\Ai\Requests\ReviewAiReportRequest;
use App\Modules\Ai\Resources\AiGeneratedReportResource;
use App\Modules\Ai\Services\AiReportService;
use App\Modules\Reporting\Services\ReportingScopeAndFilterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AiReportController extends Controller
{
    public function __construct(
        protected AiReportService $reportService,
        protected ReportingScopeAndFilterService $scopeFilter
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewInsights', AiGeneratedReport::class);

        $actor = $request->user();
        $context = $this->scopeFilter->resolveContext($actor, []);
        $query = AiGeneratedReport::query()
            ->with(['administrativeUnit', 'generator', 'reviewer', 'approver'])
            ->orderByDesc('created_at');

        if ($context['is_external_partner']) {
            $query->where('status', AiGeneratedReport::STATUS_APPROVED);
        } elseif (!$context['is_national']) {
            $unitIds = AdministrativeUnit::query()
                ->where(function ($q) use ($context) {
                    foreach ($context['accessible_paths'] as $p) {
                        $norm = rtrim((string) $p, '/') . '/';
                        $q->orWhere('ancestry_path', 'like', $norm . '%');
                    }
                })
                ->pluck('id');
            $query->whereIn('administrative_unit_id', $unitIds);

            if ($actor->organization_id) {
                $isCoordinator = $actor->hasAnyRole([
                    'ROLE_DIVISIONAL_COMMISSIONER',
                    'ROLE_DEPUTY_COMMISSIONER',
                    'ROLE_DRRO',
                    'ROLE_UNO',
                    'ROLE_PIO',
                ]);
                if (!$isCoordinator) {
                    $query->where(function ($q) use ($actor) {
                        $q->where('organization_id', $actor->organization_id)
                            ->orWhere('generated_by', $actor->id);
                    });
                }
            }
        }

        if ($request->filled('report_type')) {
            $query->where('report_type', strtoupper((string) $request->query('report_type')));
        }
        if ($request->filled('status')) {
            $query->where('status', strtoupper((string) $request->query('status')));
        }

        $items = $query->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => AiGeneratedReportResource::collection($items->items()),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'total' => $items->total(),
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function store(GenerateAiReportRequest $request): JsonResponse
    {
        Gate::authorize('generateReport', AiGeneratedReport::class);

        try {
            $report = $this->reportService->createReport($request->user(), $request->validated());
        } catch (AiProviderException $e) {
            return response()->json([
                'success' => false,
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
                'timestamp' => now()->toIso8601String(),
            ], $e->httpStatus);
        }

        $statusCode = $report->is_async ? 202 : 201;

        return response()->json([
            'success' => true,
            'data' => new AiGeneratedReportResource($report),
            'message' => $report->is_async
                ? 'AI report generation queued for background processing. Human review is required before official use.'
                : 'AI advisory draft report generated. Human officer review and approval required before official use.',
            'timestamp' => now()->toIso8601String(),
        ], $statusCode);
    }

    public function show(AiGeneratedReport $aiReport): JsonResponse
    {
        Gate::authorize('viewReport', $aiReport);

        $aiReport->load(['administrativeUnit', 'generator', 'reviewer', 'approver']);

        return response()->json([
            'success' => true,
            'data' => new AiGeneratedReportResource($aiReport),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function submitReview(ReviewAiReportRequest $request, AiGeneratedReport $aiReport): JsonResponse
    {
        Gate::authorize('viewReport', $aiReport);
        Gate::authorize('generateReport', AiGeneratedReport::class);

        $updated = $this->reportService->submitForReview(
            $request->user(),
            $aiReport,
            $request->validated('notes')
        );

        return response()->json([
            'success' => true,
            'data' => new AiGeneratedReportResource($updated),
            'message' => 'AI draft report submitted for human officer review.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function approve(ReviewAiReportRequest $request, AiGeneratedReport $aiReport): JsonResponse
    {
        Gate::authorize('approveReport', $aiReport);

        $updated = $this->reportService->approveReport(
            $request->user(),
            $aiReport,
            $request->validated('notes')
        );

        return response()->json([
            'success' => true,
            'data' => new AiGeneratedReportResource($updated),
            'message' => 'AI report approved by authorized human officer for official use.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function reject(ReviewAiReportRequest $request, AiGeneratedReport $aiReport): JsonResponse
    {
        Gate::authorize('viewReport', $aiReport);
        Gate::authorize('generateReport', AiGeneratedReport::class);

        $reason = (string) ($request->validated('reason') ?: $request->validated('notes') ?: 'Rejected during human officer review.');
        $updated = $this->reportService->rejectReport($request->user(), $aiReport, $reason);

        return response()->json([
            'success' => true,
            'data' => new AiGeneratedReportResource($updated),
            'message' => 'AI draft report rejected.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
