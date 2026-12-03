<?php

namespace App\Modules\Audit\Controllers\Api\V1;

use App\Core\Models\AuditLog;
use App\Modules\Audit\Requests\AuditExportRequest;
use App\Modules\Audit\Requests\AuditReportRequest;
use App\Modules\Audit\Services\AuditReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AuditReportController extends Controller
{
    public function __construct(
        protected AuditReportService $reportService
    ) {}

    public function userActivity(AuditReportRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        return response()->json([
            'success' => true,
            'data' => $this->reportService->generateReport(
                $request->user(),
                AuditReportService::REPORT_USER_ACTIVITY,
                $request->validated()
            ),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function administrativeActivity(AuditReportRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        return response()->json([
            'success' => true,
            'data' => $this->reportService->generateReport(
                $request->user(),
                AuditReportService::REPORT_ADMINISTRATIVE_ACTIVITY,
                $request->validated()
            ),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function recordModification(AuditReportRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        return response()->json([
            'success' => true,
            'data' => $this->reportService->generateReport(
                $request->user(),
                AuditReportService::REPORT_RECORD_MODIFICATION,
                $request->validated()
            ),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function approvalHistory(AuditReportRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        return response()->json([
            'success' => true,
            'data' => $this->reportService->generateReport(
                $request->user(),
                AuditReportService::REPORT_APPROVAL_HISTORY,
                $request->validated()
            ),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function securityEvents(AuditReportRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        return response()->json([
            'success' => true,
            'data' => $this->reportService->generateReport(
                $request->user(),
                AuditReportService::REPORT_SECURITY_EVENT,
                $request->validated()
            ),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function export(AuditExportRequest $request): Response
    {
        Gate::authorize('export', AuditLog::class);

        $validated = $request->validated();
        $result = $this->reportService->buildExport(
            $request->user(),
            $validated,
            $validated['format'],
            $validated['report_type'] ?? null
        );

        return response($result['bytes'], 200, [
            'Content-Type' => $result['mime'],
            'Content-Disposition' => 'attachment; filename="' . $result['file_name'] . '"',
            'X-Export-SHA256' => $result['sha256'],
            'X-Export-Row-Count' => (string) $result['count'],
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
