<?php

namespace App\Modules\Audit\Controllers\Api\V1;

use App\Core\Models\AuditLog;
use App\Core\Services\AuditService;
use App\Modules\Audit\Requests\AuditLogFilterRequest;
use App\Modules\Audit\Resources\AuditLogResource;
use App\Modules\Audit\Services\AuditQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function __construct(
        protected AuditQueryService $queryService,
        protected AuditService $auditService
    ) {}

    public function index(AuditLogFilterRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        $filters = $request->validated();
        $query = $this->queryService->scopedBaseQuery($request->user())
            ->with(['user', 'administrativeUnit', 'organization']);

        $this->queryService->applyFilters($query, $filters);

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));

        $paginator = $query->orderBy($sortBy, $sortDir)
            ->orderByDesc('sequence_no')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => AuditLogResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function show(Request $request, AuditLog $auditLog): JsonResponse
    {
        Gate::authorize('viewLog', $auditLog);

        $auditLog->load(['user', 'administrativeUnit', 'organization']);

        $this->auditService->record(
            'AUDIT_LOG_VIEWED',
            AuditLog::class,
            $auditLog->id,
            null,
            [
                'viewed_action_name' => $auditLog->action_name,
                'viewed_module_code' => $auditLog->module_code,
                'viewed_auditable_id' => $auditLog->auditable_id,
            ],
            $request->user(),
            $auditLog->administrative_unit_id ?? $request->user()?->administrative_unit_id,
            [
                'module_code' => 'audit',
                'event_type' => AuditService::EVENT_AUDIT_ACCESS,
                'severity' => AuditService::SEVERITY_INFO,
                'summary' => "Viewed audit event detail {$auditLog->id} ({$auditLog->action_name}).",
            ]
        );

        return response()->json([
            'success' => true,
            'data' => new AuditLogResource($auditLog),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function piiAccessLogs(AuditLogFilterRequest $request): JsonResponse
    {
        Gate::authorize('viewPiiAccess', AuditLog::class);

        $filters = $request->validated();
        $query = $this->queryService->scopedBaseQuery($request->user(), true)
            ->with(['user', 'administrativeUnit', 'organization']);

        $this->queryService->applyFilters($query, $filters);

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $paginator = $query->orderByDesc('created_at')->paginate($perPage);

        $this->auditService->record(
            'AUDIT_PII_ACCESS_LOG_VIEWED',
            AuditLog::class,
            null,
            null,
            ['total_matching' => $paginator->total()],
            $request->user(),
            $request->user()?->administrative_unit_id,
            [
                'module_code' => 'audit',
                'event_type' => AuditService::EVENT_AUDIT_ACCESS,
                'severity' => AuditService::SEVERITY_HIGH,
                'summary' => 'Inspected PII decryption audit log ledger.',
            ]
        );

        return response()->json([
            'success' => true,
            'data' => AuditLogResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function update(Request $request, AuditLog $auditLog): JsonResponse
    {
        Gate::authorize('update', $auditLog);

        return response()->json([
            'success' => false,
            'error' => [
                'code' => 'IMMUTABLE_AUDIT_LOG',
                'message' => 'Audit trail records are append-only and cannot be modified.',
            ],
        ], 403);
    }

    public function destroy(Request $request, AuditLog $auditLog): JsonResponse
    {
        Gate::authorize('delete', $auditLog);

        return response()->json([
            'success' => false,
            'error' => [
                'code' => 'IMMUTABLE_AUDIT_LOG',
                'message' => 'Audit trail records are append-only and cannot be deleted.',
            ],
        ], 403);
    }
}
