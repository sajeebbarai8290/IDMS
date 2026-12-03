<?php

namespace App\Modules\Reporting\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Requests\ExportReportRequest;
use App\Modules\Reporting\Resources\ReportExportResource;
use App\Modules\Reporting\Services\ReportExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function __construct(
        protected ReportExportService $exportService
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('exportAnalytics', ReportExport::class);

        $paginated = $this->exportService->listExports(
            $request->user(),
            $request->only(['format', 'status', 'administrative_unit_id', 'per_page'])
        );

        return response()->json([
            'success' => true,
            'data' => ReportExportResource::collection($paginated->items()),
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

    public function store(ExportReportRequest $request): JsonResponse
    {
        $export = $this->exportService->requestExport($request->user(), $request->validated());

        $statusCode = $export->status === ReportExport::STATUS_COMPLETED ? 201 : 202;

        return response()->json([
            'success' => true,
            'message' => $export->status === ReportExport::STATUS_COMPLETED
                ? 'Analytical report export generated and ready for download.'
                : 'Large export queued for background processing.',
            'data' => new ReportExportResource($export),
            'timestamp' => now()->toIso8601String(),
        ], $statusCode);
    }

    public function show(ReportExport $export): JsonResponse
    {
        Gate::authorize('viewExport', $export);

        return response()->json([
            'success' => true,
            'data' => new ReportExportResource($export->load('requester')),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function download(Request $request, ReportExport $export): StreamedResponse
    {
        Gate::authorize('viewExport', $export);

        return $this->exportService->downloadExport($request->user(), $export);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        Gate::authorize('exportAnalytics', ReportExport::class);

        $paginated = $this->exportService->listExportAuditLogs(
            $request->user(),
            $request->only(['administrative_unit_id', 'per_page', 'page'])
        );

        $items = collect($paginated->items())->map(fn ($log) => [
            'id' => $log->id,
            'action_name' => $log->action_name,
            'entity_id' => $log->entity_id,
            'new_values' => $log->new_values,
            'actor' => $log->user ? [
                'id' => $log->user->id,
                'name_en' => $log->user->full_name_en,
                'name_bn' => $log->user->full_name_bn,
                'email' => $log->user->email,
            ] : null,
            'administrative_unit' => $log->administrativeUnit ? [
                'id' => $log->administrativeUnit->id,
                'name_en' => $log->administrativeUnit->name_en,
                'name_bn' => $log->administrativeUnit->name_bn,
                'tier_level' => $log->administrativeUnit->tier_level,
            ] : null,
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at?->toIso8601String(),
        ])->all();

        return response()->json([
            'success' => true,
            'data' => $items,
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
}
