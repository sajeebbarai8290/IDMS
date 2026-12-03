<?php

namespace App\Modules\Gis\Services;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\Beneficiary\Models\Household;
use App\Modules\DamageAssessment\Models\DamageAssessment;
use App\Modules\DamageAssessment\Models\DamageCategory;
use App\Modules\Disaster\Models\DisasterCategory;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Gis\Models\Geofence;
use App\Modules\Gis\Models\SpatialDatasetSource;
use App\Modules\Gis\Models\SpatialFeature;
use App\Modules\Gis\Models\SpatialLayer;
use App\Modules\Relief\Models\DistributionPoint;
use App\Modules\Relief\Models\ReliefAllocation;
use App\Modules\Resource\Models\ResourceAsset;
use App\Modules\Response\Models\ResponseCenter;
use App\Modules\Response\Models\ResponseOperation;
use App\Modules\UserManagement\Models\Organization;
use App\Modules\Warehouse\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Serves permission-checked, jurisdiction-scoped RFC 7946 GeoJSON layers,
 * heatmaps, map search, and proximity analytics across IDMS modules.
 */
class GisLayerService
{
    public function __construct(
        protected PostGisGeometryService $geometryService,
        protected GeoServerService $geoServerService
    ) {
    }

    public function getDashboardSummary(User $user): array
    {
        $version = (int) Cache::get('gis:cache_version', 1);
        $scopePath = $user->isNationalScope() ? 'NATIONAL' : ($user->getAdministrativeScope()['ancestry_path'] ?? '/');
        $cacheKey = 'gis:dashboard:v' . $version . ':' . md5($user->id . ':' . $scopePath . ':' . $user->role_code);

        return Cache::remember($cacheKey, now()->addSeconds(90), function () use ($user) {
            $disasterCount = DisasterEvent::query()->inJurisdiction($user)->count();
            $warehouseCount = Warehouse::query()->inJurisdiction($user)->where('is_active', true)->count();
            $distPointCount = DistributionPoint::query()->inJurisdiction($user)->where('is_active', true)->count();
            $responseCenterCount = ResponseCenter::query()->inJurisdiction($user)->where('is_active', true)->count();
            $damageCount = DamageAssessment::query()->inJurisdiction($user)->count();
            $featureCount = SpatialFeature::query()->inJurisdiction($user)->where('status', 'ACTIVE')->count();
            $geofenceCount = Geofence::query()->inJurisdiction($user)->where('is_active', true)->count();

            $totalAdminUnits = AdministrativeUnit::whereIn('tier_level', ['DIVISION', 'DISTRICT', 'UPAZILA', 'UNION'])->count();
            $importedBoundaries = AdministrativeUnit::whereIn('tier_level', ['DIVISION', 'DISTRICT', 'UPAZILA', 'UNION'])
                ->whereNotNull('boundary_geojson')
                ->count();

            $beneficiaryCount = 0;
            if ($this->canViewBeneficiaryLayer($user)) {
                $beneficiaryCount = Household::query()->inJurisdiction($user)->whereNotNull('latitude')->whereNotNull('longitude')->count();
            }

            $layers = SpatialLayer::where('is_active', true)
                ->orderBy('sort_order')
                ->get()
                ->filter(fn (SpatialLayer $layer) => $this->geoServerService->userCanAccessLayer($user, $layer))
                ->values();

            $organizations = Organization::query()
                ->inJurisdiction($user)
                ->where('is_active', true)
                ->orderBy('name_en')
                ->get(['id', 'org_code', 'name_en', 'name_bn', 'tier_level', 'administrative_unit_id']);

            return [
                'counts' => [
                    'disasters' => $disasterCount,
                    'warehouses' => $warehouseCount,
                    'distribution_points' => $distPointCount,
                    'response_centers' => $responseCenterCount,
                    'damage_assessments' => $damageCount,
                    'spatial_features' => $featureCount,
                    'geofences' => $geofenceCount,
                    'beneficiary_points' => $beneficiaryCount,
                ],
                'administrative_boundaries' => [
                    'total_units' => $totalAdminUnits,
                    'official_polygons_imported' => $importedBoundaries,
                    'coverage_percent' => $totalAdminUnits > 0 ? round(($importedBoundaries / $totalAdminUnits) * 100, 1) : 0.0,
                ],
                'dataset_sources' => SpatialDatasetSource::orderByDesc('imported_at')->get(),
                'layers' => $layers,
                'geoserver' => $this->geoServerService->getWorkspaceConfig($user),
                'lookups' => [
                    'disaster_categories' => DisasterCategory::where('is_active', true)->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn']),
                    'damage_categories' => DamageCategory::where('is_active', true)->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn']),
                    'organizations' => $organizations,
                    'disasters' => DisasterEvent::query()->inJurisdiction($user)->orderByDesc('declaration_date')->limit(25)->get(['id', 'disaster_code', 'name_en', 'name_bn', 'severity_level']),
                    'response_operations' => ResponseOperation::query()->inJurisdiction($user)->orderByDesc('created_at')->limit(25)->get(['id', 'operation_no', 'title_en', 'title_bn', 'status']),
                ],
                'permissions' => [
                    'can_view_beneficiary_layer' => $this->canViewBeneficiaryLayer($user),
                    'beneficiary_aggregated_only' => $user->hasRole('ROLE_EXTERNAL_PARTNER'),
                    'can_manage_features' => $user->hasRole('ROLE_SUPER_ADMIN')
                        || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
                        || $user->hasPermission('gis.feature.manage')
                        || $user->hasPermission('disaster.hazard_map.manage'),
                    'can_manage_geofences' => $user->hasRole('ROLE_SUPER_ADMIN')
                        || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
                        || $user->hasPermission('gis.geofence.manage')
                        || $user->hasPermission('disaster.hazard_map.manage'),
                    'can_import_boundaries' => $user->hasRole('ROLE_SUPER_ADMIN')
                        || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
                        || $user->hasPermission('gis.boundary.import'),
                ],
            ];
        });
    }

    /**
     * Fetch a jurisdiction-scoped RFC 7946 GeoJSON FeatureCollection for the requested layer.
     */
    public function getLayerFeatures(User $user, string $layerCode, array $filters = []): array
    {
        $layer = SpatialLayer::where('layer_code', $layerCode)->first();
        if ($layer && !$this->geoServerService->userCanAccessLayer($user, $layer)) {
            throw new AuthorizationException("Unauthorized to access GIS layer [{$layerCode}].");
        }

        $targetPathPrefix = $this->resolveAdminPathPrefix($user, $filters);

        $features = match ($layerCode) {
            'admin_boundaries' => $this->collectAdminBoundaryFeatures($user, $filters, $targetPathPrefix),
            'disasters' => $this->collectDisasterFeatures($user, $filters, $targetPathPrefix),
            'affected_zones' => $this->collectAffectedZoneFeatures($user, $filters, $targetPathPrefix),
            'warehouses' => $this->collectWarehouseFeatures($user, $filters, $targetPathPrefix),
            'distribution_points' => $this->collectDistributionPointFeatures($user, $filters, $targetPathPrefix),
            'response_centers' => $this->collectResponseCenterFeatures($user, $filters, $targetPathPrefix),
            'damage_assessments' => $this->collectDamageFeatures($user, $filters, $targetPathPrefix),
            'beneficiaries' => $this->collectProtectedBeneficiaryFeatures($user, $filters, $targetPathPrefix),
            'spatial_features' => $this->collectCustomSpatialFeatures($user, $filters, $targetPathPrefix),
            'geofences' => $this->collectGeofenceFeatures($user, $filters, $targetPathPrefix),
            default => throw new InvalidArgumentException("Unknown GIS layer code [{$layerCode}]."),
        };

        $radiusFilter = null;
        if (isset($filters['lat'], $filters['lng'], $filters['radius_km'])) {
            $radiusFilter = [
                'lat' => (float) $filters['lat'],
                'lng' => (float) $filters['lng'],
                'radius_km' => (float) $filters['radius_km'],
            ];
        }

        $polygonGeometry = null;
        if (!empty($filters['polygon'])) {
            $rawPoly = is_string($filters['polygon']) ? json_decode($filters['polygon'], true) : $filters['polygon'];
            if (is_array($rawPoly)) {
                $polygonGeometry = $this->geometryService->normalizeGeometry($rawPoly);
            }
        }

        $filtered = $this->geometryService->filterGeoJsonFeatures(
            $features,
            $filters['bbox'] ?? null,
            $radiusFilter,
            $polygonGeometry
        );

        $totalFiltered = count($filtered);
        $pagination = null;
        if (!empty($filters['per_page'])) {
            $perPage = max(1, min(1000, (int) $filters['per_page']));
            $page = max(1, (int) ($filters['page'] ?? 1));
            $filtered = array_slice($filtered, ($page - 1) * $perPage, $perPage);
            $pagination = [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalFiltered,
                'last_page' => (int) ceil($totalFiltered / $perPage),
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'layer_code' => $layerCode,
            'crs' => ['type' => 'name', 'properties' => ['name' => 'EPSG:4326']],
            'count' => count($filtered),
            'total_available' => $totalFiltered,
            'pagination' => $pagination,
            'metadata' => [
                'scoped_by_jurisdiction' => !$user->isNationalScope(),
                'protected_pii_mode' => $layerCode === 'beneficiaries'
                    ? ($user->hasRole('ROLE_EXTERNAL_PARTNER') ? 'AGGREGATED_DENSITY_ONLY' : 'ANONYMIZED_SCOPED_POINTS')
                    : null,
            ],
            'features' => $filtered,
        ];
    }

    /**
     * Generate weighted point tuples for OpenLayers Heatmap layer.
     */
    public function getHeatmapData(User $user, string $source, array $filters = []): array
    {
        if ($source === 'beneficiaries' && !$this->canViewBeneficiaryLayer($user)) {
            throw new AuthorizationException('Unauthorized to view beneficiary vulnerability heatmap.');
        }

        $targetPathPrefix = $this->resolveAdminPathPrefix($user, $filters);
        $points = [];

        if ($source === 'disasters') {
            $fc = $this->collectDisasterFeatures($user, $filters, $targetPathPrefix);
            foreach ($fc as $f) {
                $coords = $f['geometry']['coordinates'] ?? null;
                if (!$coords) {
                    continue;
                }
                $weight = match ($f['properties']['severity_level'] ?? 'WARNING') {
                    'CATASTROPHIC' => 1.0,
                    'GREAT_DANGER' => 0.9,
                    'DANGER' => 0.75,
                    'WARNING' => 0.5,
                    default => 0.35,
                };
                $points[] = ['lat' => $coords[1], 'lng' => $coords[0], 'weight' => $weight];
            }
        } elseif ($source === 'damage_assessments') {
            $fc = $this->collectDamageFeatures($user, $filters, $targetPathPrefix);
            foreach ($fc as $f) {
                $coords = $f['geometry']['coordinates'] ?? null;
                if (!$coords) {
                    continue;
                }
                $weight = match ($f['properties']['severity_level'] ?? 'MODERATE') {
                    'CRITICAL' => 1.0,
                    'SEVERE' => 0.8,
                    'MODERATE' => 0.55,
                    default => 0.3,
                };
                $points[] = ['lat' => $coords[1], 'lng' => $coords[0], 'weight' => $weight];
            }
        } elseif ($source === 'beneficiaries') {
            $fc = $this->collectProtectedBeneficiaryFeatures($user, $filters, $targetPathPrefix);
            foreach ($fc as $f) {
                $coords = $f['geometry']['coordinates'] ?? null;
                if (!$coords) {
                    continue;
                }
                $score = (float) ($f['properties']['vulnerability_score'] ?? 50);
                $points[] = ['lat' => $coords[1], 'lng' => $coords[0], 'weight' => max(0.15, min(1.0, $score / 100.0))];
            }
        } else {
            throw new InvalidArgumentException("Unsupported heatmap source [{$source}].");
        }

        return [
            'source' => $source,
            'count' => count($points),
            'points' => $points,
        ];
    }

    /**
     * Unified spatial search across administrative boundaries, disasters, warehouses,
     * distribution points, spatial features, and geofences.
     */
    public function searchMap(User $user, string $query, array $filters = []): array
    {
        $term = trim($query);
        if ($term === '') {
            return ['results' => [], 'total' => 0];
        }

        $escapedTerm = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
        $like = '%' . strtolower($escapedTerm) . '%';
        $bnLike = "%{$escapedTerm}%";
        $results = [];

        $adminUnits = AdministrativeUnit::query()
            ->where(function ($q) use ($like, $bnLike) {
                $q->whereRaw('LOWER(name_en) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhere('name_bn', 'like', $bnLike);
            })
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->limit(8)
            ->get();

        foreach ($adminUnits as $u) {
            if (!$user->isNationalScope()) {
                $scopePath = rtrim($user->getAdministrativeScope()['ancestry_path'] ?? '/', '/');
                if ($scopePath !== '' && !str_starts_with($u->ancestry_path, $scopePath)) {
                    continue;
                }
            }
            $results[] = [
                'layer' => 'admin_boundaries',
                'id' => $u->id,
                'title_en' => $u->name_en,
                'title_bn' => $u->name_bn,
                'subtitle' => "{$u->tier_level} ({$u->code})",
                'lat' => (float) $u->latitude,
                'lng' => (float) $u->longitude,
            ];
        }

        DisasterEvent::query()
            ->inJurisdiction($user)
            ->where(function ($q) use ($like, $term) {
                $q->whereRaw('LOWER(name_en) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(disaster_code) LIKE ?', [$like])
                    ->orWhere('name_bn', 'like', "%{$term}%");
            })
            ->whereNotNull('epicenter_lat')
            ->limit(6)
            ->get()
            ->each(function (DisasterEvent $d) use (&$results) {
                $results[] = [
                    'layer' => 'disasters',
                    'id' => $d->id,
                    'title_en' => $d->name_en,
                    'title_bn' => $d->name_bn ?? $d->name_en,
                    'subtitle' => "{$d->disaster_code} • {$d->severity_level}",
                    'lat' => (float) $d->epicenter_lat,
                    'lng' => (float) $d->epicenter_lng,
                ];
            });

        Warehouse::query()
            ->inJurisdiction($user)
            ->where(function ($q) use ($like, $term) {
                $q->whereRaw('LOWER(warehouse_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(warehouse_code) LIKE ?', [$like])
                    ->orWhere('warehouse_name_bn', 'like', "%{$term}%");
            })
            ->whereNotNull('latitude')
            ->limit(6)
            ->get()
            ->each(function (Warehouse $w) use (&$results) {
                $results[] = [
                    'layer' => 'warehouses',
                    'id' => $w->id,
                    'title_en' => $w->warehouse_name,
                    'title_bn' => $w->warehouse_name_bn ?? $w->warehouse_name,
                    'subtitle' => "{$w->warehouse_code} • {$w->tier}",
                    'lat' => (float) $w->latitude,
                    'lng' => (float) $w->longitude,
                ];
            });

        DistributionPoint::query()
            ->inJurisdiction($user)
            ->where(function ($q) use ($like, $term) {
                $q->whereRaw('LOWER(point_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(point_code) LIKE ?', [$like])
                    ->orWhere('point_name_bn', 'like', "%{$term}%");
            })
            ->whereNotNull('latitude')
            ->limit(6)
            ->get()
            ->each(function (DistributionPoint $dp) use (&$results) {
                $results[] = [
                    'layer' => 'distribution_points',
                    'id' => $dp->id,
                    'title_en' => $dp->point_name,
                    'title_bn' => $dp->point_name_bn ?? $dp->point_name,
                    'subtitle' => $dp->point_code,
                    'lat' => (float) $dp->latitude,
                    'lng' => (float) $dp->longitude,
                ];
            });

        SpatialFeature::query()
            ->inJurisdiction($user)
            ->where(function ($q) use ($like, $term) {
                $q->whereRaw('LOWER(title_en) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(feature_code) LIKE ?', [$like])
                    ->orWhere('title_bn', 'like', "%{$term}%");
            })
            ->whereNotNull('latitude')
            ->limit(6)
            ->get()
            ->each(function (SpatialFeature $sf) use (&$results) {
                $results[] = [
                    'layer' => 'spatial_features',
                    'id' => $sf->id,
                    'title_en' => $sf->title_en,
                    'title_bn' => $sf->title_bn ?? $sf->title_en,
                    'subtitle' => "{$sf->feature_code} • {$sf->geometry_type}",
                    'lat' => (float) $sf->latitude,
                    'lng' => (float) $sf->longitude,
                ];
            });

        return [
            'query' => $term,
            'total' => count($results),
            'results' => $results,
        ];
    }

    /**
     * Find nearest facilities/disasters from coordinates and evaluate active geofences.
     */
    public function findNearestAndEvaluateGeofences(User $user, float $lat, float $lng, string $target = 'warehouses', int $limit = 5): array
    {
        $items = match ($target) {
            'distribution_points' => DistributionPoint::query()->inJurisdiction($user)->where('is_active', true)->whereNotNull('latitude')->whereNotNull('longitude')->get()
                ->map(fn (DistributionPoint $dp) => [
                    'id' => $dp->id,
                    'code' => $dp->point_code,
                    'name_en' => $dp->point_name,
                    'name_bn' => $dp->point_name_bn,
                    'lat' => (float) $dp->latitude,
                    'lng' => (float) $dp->longitude,
                    'distance_km' => $this->geometryService->haversineDistanceKm($lat, $lng, (float) $dp->latitude, (float) $dp->longitude),
                ]),
            'disasters' => DisasterEvent::query()->inJurisdiction($user)->whereNotNull('epicenter_lat')->whereNotNull('epicenter_lng')->get()
                ->map(fn (DisasterEvent $d) => [
                    'id' => $d->id,
                    'code' => $d->disaster_code,
                    'name_en' => $d->name_en,
                    'name_bn' => $d->name_bn,
                    'lat' => (float) $d->epicenter_lat,
                    'lng' => (float) $d->epicenter_lng,
                    'distance_km' => $this->geometryService->haversineDistanceKm($lat, $lng, (float) $d->epicenter_lat, (float) $d->epicenter_lng),
                ]),
            default => Warehouse::query()->inJurisdiction($user)->where('is_active', true)->whereNotNull('latitude')->whereNotNull('longitude')->get()
                ->map(fn (Warehouse $w) => [
                    'id' => $w->id,
                    'code' => $w->warehouse_code,
                    'name_en' => $w->warehouse_name,
                    'name_bn' => $w->warehouse_name_bn,
                    'lat' => (float) $w->latitude,
                    'lng' => (float) $w->longitude,
                    'distance_km' => $this->geometryService->haversineDistanceKm($lat, $lng, (float) $w->latitude, (float) $w->longitude),
                ]),
        };

        $nearest = $items->sortBy('distance_km')->values()->take($limit)->all();

        $activeFences = Geofence::query()->inJurisdiction($user)->where('is_active', true)->get();
        $matches = [];
        foreach ($activeFences as $fence) {
            $eval = $this->geometryService->evaluateGeofencePoint($fence, $lat, $lng);
            if ($eval['inside']) {
                $matches[] = [
                    'geofence_id' => $fence->id,
                    'fence_code' => $fence->fence_code,
                    'name_en' => $fence->name_en,
                    'name_bn' => $fence->name_bn,
                    'fence_type' => $fence->fence_type,
                    'severity_level' => $fence->severity_level,
                    'alert_on_entry' => $fence->alert_on_entry,
                    'distance_to_center_km' => $eval['distance_to_center_km'],
                ];
            }
        }

        return [
            'origin' => ['lat' => $lat, 'lng' => $lng],
            'target_layer' => $target,
            'nearest' => $nearest,
            'inside_geofences' => $matches,
        ];
    }

    protected function canViewBeneficiaryLayer(User $user): bool
    {
        return $user->hasRole('ROLE_SUPER_ADMIN')
            || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
            || $user->hasPermission('gis.beneficiary_layer.view')
            || $user->hasPermission('beneficiary.household.view');
    }

    protected function resolveAdminPathPrefix(User $user, array $filters): ?string
    {
        if (!empty($filters['organization_id'])) {
            $org = Organization::find($filters['organization_id']);
            if (!$org) {
                return null;
            }
            if (!$user->isNationalScope() && $org->administrative_unit_id) {
                $orgUnit = AdministrativeUnit::find($org->administrative_unit_id);
                $userPath = rtrim($user->getAdministrativeScope()['ancestry_path'] ?? '/', '/') . '/';
                $orgPath = rtrim($orgUnit?->ancestry_path ?? '/', '/') . '/';
                if (!str_starts_with($orgPath, $userPath)) {
                    throw new AuthorizationException('Selected organization falls outside your hierarchical jurisdiction.');
                }
            }
            if ($org->administrative_unit_id) {
                $unit = AdministrativeUnit::find($org->administrative_unit_id);
                return $unit ? rtrim($unit->ancestry_path, '/') . '/' : null;
            }
        }

        $selectedId = $filters['union_id']
            ?? $filters['upazila_id']
            ?? $filters['district_id']
            ?? $filters['division_id']
            ?? $filters['administrative_unit_id']
            ?? null;

        if (!$selectedId) {
            return null;
        }

        $unit = AdministrativeUnit::find($selectedId);
        return $unit ? rtrim($unit->ancestry_path, '/') . '/' : null;
    }

    protected function applyAdminSubtreeFilter(Builder $query, ?string $pathPrefix, string $adminCol = 'administrative_unit_id'): Builder
    {
        if (!$pathPrefix) {
            return $query;
        }

        $unitIds = AdministrativeUnit::where('ancestry_path', 'like', $pathPrefix . '%')
            ->orWhere('ancestry_path', rtrim($pathPrefix, '/'))
            ->pluck('id');

        return $query->whereIn($adminCol, $unitIds);
    }

    protected function collectAdminBoundaryFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $query = AdministrativeUnit::query()->where('is_active', true);

        if (!empty($filters['tier_level'])) {
            $query->where('tier_level', strtoupper((string) $filters['tier_level']));
        } else {
            $query->whereIn('tier_level', ['DIVISION', 'DISTRICT', 'UPAZILA', 'UNION']);
        }

        if (!$user->isNationalScope()) {
            $scopePath = rtrim($user->getAdministrativeScope()['ancestry_path'] ?? '/', '/') . '/';
            $query->where(function ($q) use ($scopePath) {
                $q->where('ancestry_path', 'like', $scopePath . '%')
                    ->orWhereRaw('? LIKE ancestry_path || ?', [$scopePath, '%']);
            });
        }

        if ($pathPrefix) {
            $query->where(function ($q) use ($pathPrefix) {
                $q->where('ancestry_path', 'like', $pathPrefix . '%')
                    ->orWhere('ancestry_path', rtrim($pathPrefix, '/'));
            });
        }

        return $query->orderBy('tier_level')->orderBy('name_en')->get()->map(function (AdministrativeUnit $u) {
            $hasOfficialPolygon = !empty($u->boundary_geojson);
            $geometry = $hasOfficialPolygon
                ? $u->boundary_geojson
                : (($u->latitude !== null && $u->longitude !== null)
                    ? ['type' => 'Point', 'coordinates' => [(float) $u->longitude, (float) $u->latitude]]
                    : null);

            if (!$geometry) {
                return null;
            }

            return [
                'type' => 'Feature',
                'id' => $u->id,
                'geometry' => $geometry,
                'properties' => [
                    'id' => $u->id,
                    'code' => $u->code,
                    'name_en' => $u->name_en,
                    'name_bn' => $u->name_bn,
                    'tier_level' => $u->tier_level,
                    'ancestry_path' => $u->ancestry_path,
                    'has_official_polygon' => $hasOfficialPolygon,
                    'is_centroid_fallback' => !$hasOfficialPolygon,
                    'boundary_source' => $u->boundary_source,
                    'boundary_version' => $u->boundary_version,
                    'boundary_crs' => $u->boundary_crs,
                    'boundary_license' => $u->boundary_license,
                ],
            ];
        })->filter()->values()->all();
    }

    protected function collectDisasterFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $query = DisasterEvent::query()->inJurisdiction($user);

        if (!empty($filters['severity_level'])) {
            $query->where('severity_level', strtoupper((string) $filters['severity_level']));
        }
        if (!empty($filters['lifecycle_phase'])) {
            $query->where('lifecycle_phase', strtoupper((string) $filters['lifecycle_phase']));
        }
        if (!empty($filters['disaster_category'])) {
            $cat = (string) $filters['disaster_category'];
            $query->where(function ($q) use ($cat) {
                $q->where('disaster_type', strtoupper($cat))->orWhere('category_id', $cat);
            });
        }
        if (!empty($filters['disaster_event_id'])) {
            $query->where('id', $filters['disaster_event_id']);
        }
        if (!empty($filters['date_from'])) {
            $query->whereDate('declaration_date', '>=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate('declaration_date', '<=', $filters['date_to']);
        }
        if (!empty($filters['bbox'])) {
            $this->geometryService->applyBboxFilterToLatLng($query, (string) $filters['bbox'], 'epicenter_lat', 'epicenter_lng');
        }

        $unitFilterIds = $pathPrefix
            ? AdministrativeUnit::where('ancestry_path', 'like', $pathPrefix . '%')->pluck('id')->all()
            : null;

        return $query->with('locations.administrativeUnit')->get()->map(function (DisasterEvent $event) use ($unitFilterIds) {
            if ($unitFilterIds !== null && !$event->is_national) {
                $matchesUnit = $event->locations->contains(fn ($loc) => in_array($loc->administrative_unit_id, $unitFilterIds, true));
                if (!$matchesUnit) {
                    return null;
                }
            }

            $lat = $event->epicenter_lat;
            $lng = $event->epicenter_lng;
            if (($lat === null || $lng === null) && $event->locations->isNotEmpty()) {
                $firstLoc = $event->locations->first(fn ($l) => $l->latitude !== null && $l->longitude !== null);
                if ($firstLoc) {
                    $lat = $firstLoc->latitude;
                    $lng = $firstLoc->longitude;
                }
            }

            if ($lat === null || $lng === null) {
                return null;
            }

            return [
                'type' => 'Feature',
                'id' => $event->id,
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $lng, (float) $lat],
                ],
                'properties' => [
                    'id' => $event->id,
                    'disaster_code' => $event->disaster_code,
                    'name_en' => $event->name_en,
                    'name_bn' => $event->name_bn ?? $event->name_en,
                    'disaster_type' => $event->disaster_type,
                    'severity_level' => $event->severity_level,
                    'lifecycle_phase' => $event->lifecycle_phase,
                    'is_national' => $event->is_national,
                    'is_emergency_declared' => $event->is_emergency_declared,
                    'affected_areas_summary' => $event->affected_areas_summary,
                ],
            ];
        })->filter()->values()->all();
    }

    protected function collectAffectedZoneFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $features = [];
        $events = DisasterEvent::query()->inJurisdiction($user)->with('locations.administrativeUnit')->get();
        $unitFilterIds = $pathPrefix
            ? AdministrativeUnit::where('ancestry_path', 'like', $pathPrefix . '%')->pluck('id')->all()
            : null;

        foreach ($events as $event) {
            if ($unitFilterIds !== null && !$event->is_national) {
                $matchesUnit = $event->locations->contains(fn ($loc) => in_array($loc->administrative_unit_id, $unitFilterIds, true));
                if (!$matchesUnit) {
                    continue;
                }
            }

            if (!empty($event->affected_zone_geojson['coordinates'])) {
                $features[] = [
                    'type' => 'Feature',
                    'id' => $event->id . '-zone',
                    'geometry' => $event->affected_zone_geojson,
                    'properties' => [
                        'id' => $event->id,
                        'disaster_code' => $event->disaster_code,
                        'name_en' => $event->name_en,
                        'name_bn' => $event->name_bn ?? $event->name_en,
                        'severity_level' => $event->severity_level,
                        'lifecycle_phase' => $event->lifecycle_phase,
                        'zone_source' => 'DISASTER_AFFECTED_ZONE',
                    ],
                ];
            }

            foreach ($event->locations as $loc) {
                if (!empty($loc->boundary_geojson['coordinates'])) {
                    $features[] = [
                        'type' => 'Feature',
                        'id' => $loc->id,
                        'geometry' => $loc->boundary_geojson,
                        'properties' => [
                            'id' => $loc->id,
                            'disaster_code' => $event->disaster_code,
                            'name_en' => $loc->administrativeUnit?->name_en ?? $event->name_en,
                            'name_bn' => $loc->administrativeUnit?->name_bn ?? $event->name_bn,
                            'severity_level' => $loc->severity_override ?? $event->severity_level,
                            'zone_source' => 'DISASTER_LOCATION_POLYGON',
                        ],
                    ];
                }
            }
        }

        // Include Polygon HAZARD_ZONE custom spatial features
        $zoneQuery = SpatialFeature::query()
            ->inJurisdiction($user)
            ->where('status', 'ACTIVE')
            ->whereIn('feature_category', ['HAZARD_ZONE', 'RELIEF_CORRIDOR', 'AFFECTED_ROAD']);
        $this->applyAdminSubtreeFilter($zoneQuery, $pathPrefix);

        foreach ($zoneQuery->get() as $sf) {
            $features[] = $sf->toGeoJsonFeature();
        }

        return $features;
    }

    protected function collectWarehouseFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $query = Warehouse::query()
            ->inJurisdiction($user)
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with(['administrativeUnit', 'inventories']);

        $this->applyAdminSubtreeFilter($query, $pathPrefix);
        if (!empty($filters['bbox'])) {
            $this->geometryService->applyBboxFilterToLatLng($query, (string) $filters['bbox']);
        }

        $unitIds = $query->get()->pluck('administrative_unit_id')->filter()->unique()->all();
        $resourceCountsByUnit = !empty($unitIds)
            ? ResourceAsset::whereIn('administrative_unit_id', $unitIds)
                ->where('is_active', true)
                ->where('status', ResourceAsset::STATUS_AVAILABLE)
                ->selectRaw('administrative_unit_id, COUNT(*) as total')
                ->groupBy('administrative_unit_id')
                ->pluck('total', 'administrative_unit_id')
            : collect();

        return $query->get()->map(function (Warehouse $w) use ($resourceCountsByUnit) {
            $availStock = (float) $w->inventories->sum(fn ($i) => max(0.0, (float) $i->current_quantity - (float) $i->reserved_quantity));
            $reservedStock = (float) $w->inventories->sum('reserved_quantity');

            return [
                'type' => 'Feature',
                'id' => $w->id,
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $w->longitude, (float) $w->latitude],
                ],
                'properties' => [
                    'id' => $w->id,
                    'warehouse_code' => $w->warehouse_code,
                    'name_en' => $w->warehouse_name,
                    'name_bn' => $w->warehouse_name_bn ?? $w->warehouse_name,
                    'tier' => $w->tier,
                    'capacity_mt' => (float) $w->capacity_mt,
                    'available_stock_qty' => round($availStock, 2),
                    'reserved_stock_qty' => round($reservedStock, 2),
                    'stock_batches' => $w->inventories->count(),
                    'available_resource_assets' => (int) ($resourceCountsByUnit[$w->administrative_unit_id] ?? 0),
                    'administrative_unit_id' => $w->administrative_unit_id,
                    'unit_name_en' => $w->administrativeUnit?->name_en,
                ],
            ];
        })->values()->all();
    }

    protected function collectDistributionPointFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $query = DistributionPoint::query()
            ->inJurisdiction($user)
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with(['administrativeUnit', 'vouchers']);

        $this->applyAdminSubtreeFilter($query, $pathPrefix);
        if (!empty($filters['bbox'])) {
            $this->geometryService->applyBboxFilterToLatLng($query, (string) $filters['bbox']);
        }

        $points = $query->get();
        $pointIds = $points->pluck('id')->all();
        $allocCounts = !empty($pointIds)
            ? ReliefAllocation::whereIn('distribution_point_id', $pointIds)
                ->selectRaw('distribution_point_id, COUNT(*) as total')
                ->groupBy('distribution_point_id')
                ->pluck('total', 'distribution_point_id')
            : collect();

        return $points->map(fn (DistributionPoint $dp) => [
            'type' => 'Feature',
            'id' => $dp->id,
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [(float) $dp->longitude, (float) $dp->latitude],
            ],
            'properties' => [
                'id' => $dp->id,
                'point_code' => $dp->point_code,
                'name_en' => $dp->point_name,
                'name_bn' => $dp->point_name_bn ?? $dp->point_name,
                'address' => $dp->address,
                'allocations_count' => (int) ($allocCounts[$dp->id] ?? 0),
                'vouchers_issued' => $dp->vouchers->count(),
                'total_quantity_disbursed' => round((float) $dp->vouchers->sum('quantity_disbursed'), 2),
                'administrative_unit_id' => $dp->administrative_unit_id,
                'unit_name_en' => $dp->administrativeUnit?->name_en,
            ],
        ])->values()->all();
    }

    protected function collectResponseCenterFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $query = ResponseCenter::query()
            ->inJurisdiction($user)
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with(['administrativeUnit', 'operations']);

        $this->applyAdminSubtreeFilter($query, $pathPrefix);
        if (!empty($filters['bbox'])) {
            $this->geometryService->applyBboxFilterToLatLng($query, (string) $filters['bbox']);
        }

        return $query->get()->map(function (ResponseCenter $center) {
            $activeOps = $center->operations->whereIn('status', [
                ResponseOperation::STATUS_PLANNED,
                ResponseOperation::STATUS_ACTIVATED,
                ResponseOperation::STATUS_ONGOING,
            ]);

            return [
                'type' => 'Feature',
                'id' => $center->id,
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $center->longitude, (float) $center->latitude],
                ],
                'properties' => [
                    'id' => $center->id,
                    'center_code' => $center->center_code,
                    'center_type' => $center->center_type,
                    'name_en' => $center->name_en,
                    'name_bn' => $center->name_bn,
                    'active_operations_count' => $activeOps->count(),
                    'total_operations_count' => $center->operations->count(),
                    'administrative_unit_id' => $center->administrative_unit_id,
                    'unit_name_en' => $center->administrativeUnit?->name_en,
                ],
            ];
        })->values()->all();
    }

    protected function collectDamageFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $query = DamageAssessment::query()
            ->inJurisdiction($user)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with(['administrativeUnit', 'sectorItems.category']);

        if (!empty($filters['disaster_event_id'])) {
            $query->where('disaster_event_id', $filters['disaster_event_id']);
        }
        if (!empty($filters['severity_level'])) {
            $query->where('severity_level', strtoupper((string) $filters['severity_level']));
        }
        if (!empty($filters['damage_category_id'])) {
            $catId = $filters['damage_category_id'];
            $query->whereHas('sectorItems', fn ($q) => $q->where('category_id', $catId));
        }
        if (!empty($filters['date_from'])) {
            $query->whereDate('assessment_date', '>=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate('assessment_date', '<=', $filters['date_to']);
        }
        $this->applyAdminSubtreeFilter($query, $pathPrefix);
        if (!empty($filters['bbox'])) {
            $this->geometryService->applyBboxFilterToLatLng($query, (string) $filters['bbox']);
        }

        return $query->get()->map(fn (DamageAssessment $da) => [
            'type' => 'Feature',
            'id' => $da->id,
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [(float) $da->longitude, (float) $da->latitude],
            ],
            'properties' => [
                'id' => $da->id,
                'reference_no' => $da->reference_no,
                'd_form_code' => $da->d_form_code,
                'severity_level' => $da->severity_level,
                'verification_status' => $da->verification_status,
                'affected_population' => (int) ($da->affected_population ?? 0),
                'displaced_population' => (int) ($da->displaced_population ?? 0),
                'total_estimated_loss_bdt' => (float) ($da->total_estimated_loss_bdt ?? 0),
                'sector_categories' => $da->sectorItems->pluck('sector_code')->filter()->unique()->values()->all(),
                'unit_name_en' => $da->administrativeUnit?->name_en,
            ],
        ])->values()->all();
    }

    /**
     * PROTECTED BENEFICIARY LAYER:
     * - Strictly requires authenticated beneficiary/GIS permission.
     * - Strips all personal identifiers (no name, NID, mobile, father/mother name).
     * - External partners receive Union/Upazila aggregated density clusters ONLY.
     * - Access is recorded in the immutable Audit Trail.
     */
    protected function collectProtectedBeneficiaryFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        if (!$this->canViewBeneficiaryLayer($user)) {
            throw new AuthorizationException('Unauthorized to access protected beneficiary GIS layer.');
        }

        $query = Household::query()
            ->inJurisdiction($user)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with('administrativeUnit');

        $this->applyAdminSubtreeFilter($query, $pathPrefix);

        $households = $query->limit(1500)->get();

        AuditLog::log(
            'gis.beneficiary_layer.accessed',
            Household::class,
            null,
            null,
            [
                'record_count' => $households->count(),
                'aggregated_mode' => $user->hasRole('ROLE_EXTERNAL_PARTNER'),
                'path_filter' => $pathPrefix,
            ],
            $user,
            null,
            ['module' => 'gis', 'severity' => 'INFO']
        );

        // External partners ONLY receive anonymized administrative cluster aggregates
        if ($user->hasRole('ROLE_EXTERNAL_PARTNER')) {
            return $households->groupBy('administrative_unit_id')->map(function ($group, $unitId) {
                $unit = $group->first()?->administrativeUnit;
                $lat = $unit?->latitude ?? $group->avg('latitude');
                $lng = $unit?->longitude ?? $group->avg('longitude');

                return [
                    'type' => 'Feature',
                    'id' => 'agg-' . $unitId,
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [round((float) $lng, 4), round((float) $lat, 4)],
                    ],
                    'properties' => [
                        'aggregated' => true,
                        'administrative_unit_id' => $unitId,
                        'unit_name_en' => $unit?->name_en ?? 'Administrative Cluster',
                        'unit_name_bn' => $unit?->name_bn ?? 'প্রশাসনিক গুচ্ছ',
                        'household_count' => $group->count(),
                        'avg_vulnerability_score' => round((float) $group->avg('vulnerability_score'), 1),
                    ],
                ];
            })->values()->all();
        }

        return $households->map(function (Household $hh) {
            return [
                'type' => 'Feature',
                'id' => $hh->id,
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $hh->longitude, (float) $hh->latitude],
                ],
                'properties' => [
                    'id' => $hh->id,
                    'household_ref' => Str::mask((string) $hh->household_code, '*', 3, 4),
                    'vulnerability_score' => (float) $hh->vulnerability_score,
                    'verification_status' => $hh->verification_status,
                    'administrative_unit_id' => $hh->administrative_unit_id,
                    'unit_name_en' => $hh->administrativeUnit?->name_en,
                    'pii_redacted' => true,
                ],
            ];
        })->values()->all();
    }

    protected function collectCustomSpatialFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $query = SpatialFeature::query()
            ->inJurisdiction($user)
            ->where('status', 'ACTIVE');

        if (!empty($filters['feature_category'])) {
            $query->where('feature_category', strtoupper((string) $filters['feature_category']));
        }
        if (!empty($filters['geometry_type'])) {
            $query->where('geometry_type', strtoupper((string) $filters['geometry_type']));
        }
        if (!empty($filters['disaster_event_id'])) {
            $query->where('disaster_event_id', $filters['disaster_event_id']);
        }
        $this->applyAdminSubtreeFilter($query, $pathPrefix);

        return $query->orderByDesc('created_at')->get()->map(fn (SpatialFeature $f) => $f->toGeoJsonFeature())->values()->all();
    }

    protected function collectGeofenceFeatures(User $user, array $filters, ?string $pathPrefix): array
    {
        $query = Geofence::query()->inJurisdiction($user);

        if (!isset($filters['include_inactive']) || !$filters['include_inactive']) {
            $query->where('is_active', true);
        }
        if (!empty($filters['fence_type'])) {
            $query->where('fence_type', strtoupper((string) $filters['fence_type']));
        }
        $this->applyAdminSubtreeFilter($query, $pathPrefix);

        return $query->orderByDesc('created_at')->get()->map(fn (Geofence $g) => $g->toGeoJsonFeature())->values()->all();
    }
}
