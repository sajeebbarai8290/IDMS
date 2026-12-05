<?php

namespace App\Modules\Gis\Services;

use App\Core\Models\User;
use App\Modules\Gis\Models\SpatialLayer;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Coordinates GeoServer OGC WMS/WFS integration, CQL organizational data scoping,
 * and authenticated WMS/WFS proxy forwarding.
 */
class GeoServerService
{
    public function getWorkspaceConfig(User $user): array
    {
        $baseUrl = rtrim((string) config('services.geoserver.url', env('GEOSERVER_URL', 'http://localhost:8090/geoserver')), '/');
        $workspace = (string) config('services.geoserver.workspace', env('GEOSERVER_WORKSPACE', 'idms'));
        $datastore = (string) config('services.geoserver.datastore', env('GEOSERVER_DATASTORE', 'idms_postgis'));

        $layers = SpatialLayer::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (SpatialLayer $layer) => $this->userCanAccessLayer($user, $layer))
            ->values();

        return [
            'workspace' => $workspace,
            'datastore' => $datastore,
            'geoserver_base_url' => $baseUrl,
            'wms_proxy_url' => '/api/v1/gis/geoserver/wms',
            'wfs_proxy_url' => '/api/v1/gis/geoserver/wfs',
            'wms_endpoint' => "{$baseUrl}/{$workspace}/wms",
            'wfs_endpoint' => "{$baseUrl}/{$workspace}/ows",
            'cql_scope_filter' => $this->buildJurisdictionCqlFilter($user),
            'projection' => 'EPSG:3857',
            'storage_srid' => 'EPSG:4326',
            'area_calculation_srid' => 'EPSG:3106',
            'published_layers' => $layers->map(fn (SpatialLayer $layer) => [
                'layer_code' => $layer->layer_code,
                'geoserver_layer_name' => $layer->geoserver_layer_name,
                'title_en' => $layer->title_en,
                'title_bn' => $layer->title_bn,
                'service_mode' => $layer->service_mode,
                'is_geoserver_published' => $layer->is_geoserver_published,
                'access_level' => $layer->access_level,
            ]),
        ];
    }

    /**
     * Build server-side OGC CQL_FILTER restricting GeoServer views to the user's hierarchy.
     */
    public function buildJurisdictionCqlFilter(User $user): string
    {
        if ($user->isNationalScope()) {
            return 'INCLUDE';
        }

        $scope = $user->getAdministrativeScope();
        $path = $scope['ancestry_path'] ?? '';
        if ($path === '' || $path === '/') {
            return 'INCLUDE';
        }

        $safePath = str_replace("'", "''", rtrim($path, '/') . '/');
        return "ancestry_path LIKE '{$safePath}%'";
    }

    /**
     * Build per-layer OGC CQL_FILTER matching native PostgreSQL column schemas
     * across multiple comma-separated GeoServer layers (delimited by `;` per OGC spec).
     *
     * @param  array<int, string>  $requestedLayers
     */
    protected function buildLayerAwareCqlFilter(User $user, array $requestedLayers): string
    {
        if ($user->isNationalScope()) {
            return 'INCLUDE';
        }

        $scope = $user->getAdministrativeScope();
        $path = $scope['ancestry_path'] ?? '';
        if ($path === '') {
            return implode(';', array_fill(0, max(1, count($requestedLayers)), 'EXCLUDE'));
        }

        if ($path === '/') {
            return 'INCLUDE';
        }

        $normPath = rtrim($path, '/') . '/';
        $safePath = str_replace("'", "''", $normPath);
        $rawUnitIds = \App\Core\Models\AdministrativeUnit::where('ancestry_path', 'like', $normPath . '%')
            ->orWhere('ancestry_path', rtrim($normPath, '/'))
            ->pluck('id')
            ->all();

        $unitIds = array_map(
            fn ($id) => "'" . str_replace("'", "''", (string) $id) . "'",
            $rawUnitIds
        );
        $unitInClause = !empty($unitIds) ? ('administrative_unit_id IN (' . implode(',', $unitIds) . ')') : 'EXCLUDE';

        $disasterIdsClause = null;
        $filters = [];
        foreach ($requestedLayers as $layerName) {
            $short = strtolower(str_replace('idms:', '', trim($layerName)));
            if ($short === 'administrative_units' || $short === 'admin_boundaries') {
                $filters[] = "ancestry_path LIKE '{$safePath}%'";
            } elseif ($short === 'disaster_events' || $short === 'disasters') {
                if ($disasterIdsClause === null) {
                    if (empty($rawUnitIds)) {
                        $disasterIdsClause = 'EXCLUDE';
                    } else {
                        $eventIds = \App\Modules\Disaster\Models\DisasterLocation::whereIn('administrative_unit_id', $rawUnitIds)
                            ->pluck('disaster_event_id')
                            ->unique()
                            ->map(fn ($id) => "'" . str_replace("'", "''", (string) $id) . "'")
                            ->all();
                        $disasterIdsClause = !empty($eventIds) ? ('id IN (' . implode(',', $eventIds) . ')') : 'EXCLUDE';
                    }
                }
                $filters[] = $disasterIdsClause;
            } else {
                $filters[] = $unitInClause;
            }
        }

        return implode(';', $filters);
    }

    /**
     * Validate allowed OGC layer and forward WMS/WFS query to GeoServer with enforced CQL scoping.
     */
    public function proxyOgcRequest(User $user, string $serviceType, array $params): array
    {
        $layerParam = (string) ($params['LAYERS'] ?? $params['layers'] ?? $params['typeName'] ?? $params['typename'] ?? '');
        if ($layerParam === '') {
            throw new RuntimeException('Requested OGC layer parameter is missing.');
        }

        // Security rule: NEVER serve protected PII beneficiary layers via GeoServer WFS/WMS
        $requestedLayers = array_filter(array_map('trim', explode(',', $layerParam)));
        foreach ($requestedLayers as $requestedLayer) {
            $lower = strtolower($requestedLayer);
            if (str_contains($lower, 'beneficiar') || str_contains($lower, 'household') || str_contains($lower, 'volunteer')) {
                throw new RuntimeException('Protected personal location layers cannot be accessed through OGC WMS/WFS.');
            }

            $layer = SpatialLayer::where('is_active', true)
                ->where('is_geoserver_published', true)
                ->where(function ($q) use ($requestedLayer) {
                    $q->where('geoserver_layer_name', $requestedLayer)
                        ->orWhere('layer_code', str_replace('idms:', '', $requestedLayer))
                        ->orWhere('geoserver_layer_name', 'idms:' . str_replace('idms:', '', $requestedLayer));
                })
                ->first();

            if (!$layer) {
                throw new RuntimeException("Requested OGC layer [{$requestedLayer}] is not on the published GeoServer allowlist.");
            }

            if (!$this->userCanAccessLayer($user, $layer)) {
                throw new RuntimeException('You do not have permission to access this spatial layer.');
            }
        }

        $baseUrl = rtrim((string) config('services.geoserver.url', env('GEOSERVER_URL', 'http://localhost:8090/geoserver')), '/');
        $workspace = (string) config('services.geoserver.workspace', env('GEOSERVER_WORKSPACE', 'idms'));
        $target = strtoupper($serviceType) === 'WFS'
            ? "{$baseUrl}/{$workspace}/ows"
            : "{$baseUrl}/{$workspace}/wms";

        $cql = $this->buildLayerAwareCqlFilter($user, $requestedLayers);
        $existingCql = trim((string) ($params['CQL_FILTER'] ?? ''));

        if ($existingCql !== '') {
            $this->assertSafeClientCqlFilter($existingCql);
        }

        if ($cql !== 'INCLUDE') {
            if ($existingCql !== '' && strtoupper($existingCql) !== 'INCLUDE') {
                $scopePerLayer = explode(';', $cql);
                $combined = array_map(function (string $scopeFilter) use ($existingCql) {
                    if ($scopeFilter === 'EXCLUDE') {
                        return 'EXCLUDE';
                    }
                    if ($scopeFilter === 'INCLUDE') {
                        return "({$existingCql})";
                    }
                    return "({$existingCql}) AND ({$scopeFilter})";
                }, $scopePerLayer);
                $params['CQL_FILTER'] = implode(';', $combined);
            } else {
                $params['CQL_FILTER'] = $cql;
            }
        } elseif ($existingCql === '') {
            unset($params['CQL_FILTER']);
        }

        $username = config('services.geoserver.username', env('GEOSERVER_ADMIN_USER'));
        $password = config('services.geoserver.password', env('GEOSERVER_ADMIN_PASSWORD'));

        $client = Http::timeout(10);
        if (!empty($username) && !empty($password)) {
            $client = $client->withBasicAuth((string) $username, (string) $password);
        }

        /** @var Response $response */
        $response = $client->get($target, $params);

        return [
            'status' => $response->status(),
            'content_type' => $response->header('Content-Type') ?? 'application/octet-stream',
            'body' => $response->body(),
        ];
    }

    public function checkHealth(): array
    {
        $baseUrl = rtrim((string) config('services.geoserver.url', env('GEOSERVER_URL', 'http://localhost:8090/geoserver')), '/');

        try {
            $res = Http::timeout(3)->get("{$baseUrl}/web/");
            return [
                'reachable' => $res->successful() || $res->status() === 302,
                'status_code' => $res->status(),
                'url' => $baseUrl,
            ];
        } catch (\Throwable $e) {
            return [
                'reachable' => false,
                'status_code' => 0,
                'url' => $baseUrl,
                'message' => 'GeoServer instance is offline or unreachable in current runtime environment.',
            ];
        }
    }

    public function userCanAccessLayer(User $user, SpatialLayer $layer): bool
    {
        if ($layer->layer_code === 'beneficiaries') {
            if ($user->hasRole('ROLE_SUPER_ADMIN')) {
                return false;
            }

            return $user->hasPermission('gis.beneficiary_layer.view')
                || $user->hasPermission('beneficiary.household.view');
        }

        if ($user->hasRole('ROLE_SUPER_ADMIN') || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')) {
            return true;
        }

        if (!$layer->required_permission) {
            return true;
        }

        return $user->hasPermission($layer->required_permission)
            || $user->hasPermission('gis.map.view');
    }

    /**
     * Reject unsafe client-supplied CQL expressions that attempt multi-filter injection,
     * SQL comment termination, or filter bypasses.
     */
    protected function assertSafeClientCqlFilter(string $filter): void
    {
        if (strlen($filter) > 512) {
            throw new RuntimeException('CQL_FILTER exceeds maximum permitted length.');
        }

        if (str_contains($filter, ';') || str_contains($filter, '--') || str_contains($filter, '/*')) {
            throw new RuntimeException('Unsafe CQL_FILTER syntax rejected.');
        }

        if (preg_match('/\b(INCLUDE|UNION|SELECT|INSERT|UPDATE|DELETE|DROP|ALTER)\b/i', $filter)) {
            throw new RuntimeException('Forbidden CQL_FILTER keyword rejected.');
        }

        if (!preg_match('/^[A-Za-z0-9_\s=<>!(),.\'\"%-]+$/', $filter)) {
            throw new RuntimeException('CQL_FILTER contains disallowed characters.');
        }
    }
}
