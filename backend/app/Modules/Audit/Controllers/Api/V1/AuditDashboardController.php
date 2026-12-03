<?php

namespace App\Modules\Audit\Controllers\Api\V1;

use App\Core\Models\AuditLog;
use App\Core\Services\AuditService;
use App\Modules\Audit\Requests\AuditLogFilterRequest;
use App\Modules\Audit\Services\AuditQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

class AuditDashboardController extends Controller
{
    public function __construct(
        protected AuditQueryService $queryService,
        protected AuditService $auditService
    ) {}

    public function summary(AuditLogFilterRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        return response()->json([
            'success' => true,
            'data' => $this->queryService->getDashboardSummary($request->user(), $request->validated()),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function lookups(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        return response()->json([
            'success' => true,
            'data' => $this->queryService->getLookups($request->user()),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function verifyIntegrity(Request $request): JsonResponse
    {
        Gate::authorize('verifyIntegrity', AuditLog::class);

        $limit = min(5000, max(1, (int) $request->query('limit', 500)));
        $result = $this->auditService->verifyChainIntegrity($limit);

        $this->auditService->record(
            $result['is_intact'] ? 'AUDIT_INTEGRITY_VERIFIED' : 'AUDIT_INTEGRITY_FAILED',
            AuditLog::class,
            null,
            null,
            [
                'checked_count' => $result['checked_count'],
                'valid_count' => $result['valid_count'],
                'tampered_count' => $result['tampered_count'],
                'is_intact' => $result['is_intact'],
            ],
            $request->user(),
            $request->user()?->administrative_unit_id,
            [
                'module_code' => 'audit',
                'event_type' => AuditService::EVENT_AUDIT_ACCESS,
                'severity' => $result['is_intact'] ? AuditService::SEVERITY_INFO : AuditService::SEVERITY_CRITICAL,
                'summary' => "Verified SHA-256 audit hash chain across {$result['checked_count']} records (intact: " . ($result['is_intact'] ? 'YES' : 'NO') . ').',
            ]
        );

        return response()->json([
            'success' => true,
            'data' => $result,
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
