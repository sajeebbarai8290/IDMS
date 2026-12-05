<?php

namespace App\Modules\Gis\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Gis\Models\SpatialLayer;
use App\Modules\Gis\Services\GeoServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class GeoServerProxyController extends Controller
{
    public function __construct(
        protected GeoServerService $geoServerService
    ) {
    }

    public function wms(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        return $this->forward($request, 'WMS');
    }

    public function wfs(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', SpatialLayer::class);

        return $this->forward($request, 'WFS');
    }

    protected function forward(Request $request, string $serviceType): Response|JsonResponse
    {
        try {
            $result = $this->geoServerService->proxyOgcRequest($request->user(), $serviceType, $request->query());

            return response($result['body'], $result['status'])
                ->header('Content-Type', $result['content_type']);
        } catch (\Throwable $e) {
            $msg = strtolower($e->getMessage());
            $statusCode = match (true) {
                str_contains($msg, 'cql_filter') => 422,
                str_contains($msg, 'permission')
                    || str_contains($msg, 'beneficiar')
                    || str_contains($msg, 'personal location')
                    || str_contains($msg, 'allowlist') => 403,
                default => 502,
            };

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $statusCode);
        }
    }
}
