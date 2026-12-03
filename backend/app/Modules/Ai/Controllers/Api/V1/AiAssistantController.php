<?php

namespace App\Modules\Ai\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiGeneratedReport;
use App\Modules\Ai\Models\AiQueryLog;
use App\Modules\Ai\Requests\AiQueryRequest;
use App\Modules\Ai\Resources\AiQueryLogResource;
use App\Modules\Ai\Services\ControlledQueryEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AiAssistantController extends Controller
{
    public function __construct(
        protected ControlledQueryEngine $queryEngine
    ) {}

    public function query(AiQueryRequest $request): JsonResponse
    {
        Gate::authorize('viewInsights', AiGeneratedReport::class);

        $validated = $request->validated();
        $filters = is_array($validated['filters'] ?? null)
            ? $validated['filters']
            : $request->only(['administrative_unit_id', 'division_id', 'district_id', 'upazila_id', 'union_id', 'date_from', 'date_to']);

        try {
            $result = $this->queryEngine->execute($request->user(), $validated['query'], $filters);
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
            'data' => $result,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        Gate::authorize('viewInsights', AiGeneratedReport::class);

        $actor = $request->user();
        $query = AiQueryLog::query()->with('user:id,full_name_en,role_code')->orderByDesc('created_at');

        if (!$actor->isNationalScope()) {
            $query->where('user_id', $actor->id);
        }

        if ($request->filled('execution_status')) {
            $query->where('execution_status', strtoupper((string) $request->query('execution_status')));
        }

        $logs = $query->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => AiQueryLogResource::collection($logs->items()),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
