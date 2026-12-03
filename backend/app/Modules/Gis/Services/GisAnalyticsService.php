<?php

namespace App\Modules\Gis\Services;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\Beneficiary\Models\Household;
use App\Modules\DamageAssessment\Models\DamageAssessment;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Gis\Models\Geofence;
use App\Modules\Gis\Models\SpatialFeature;
use App\Modules\Relief\Models\DistributionPoint;
use App\Modules\Relief\Models\DistributionVoucher;
use App\Modules\Relief\Models\ReliefAllocation;
use App\Modules\Response\Models\ResponseCenter;
use App\Modules\Warehouse\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;

/**
 * Provides Redis-cached GIS spatial analytics:
 * - Administrative area statistics across Divisions, Districts, Upazilas, Unions
 * - Privacy-preserving aggregated beneficiary vulnerability density
 * - Warehouse-to-Disaster operational distance matrices
 * - Multi-layer polygon spatial intersections
 */
class GisAnalyticsService
{
    public function __construct(
        protected PostGisGeometryService $geometryService,
        protected GisLayerService $layerService
    ) {
    }

    /**
     * Redis-cached administrative area statistics (Division, District, Upazila, or Union).
     */
    public function getAdministrativeSummary(User $user, array $filters = []): array
    {
        $tier = strtoupper((string) ($filters['tier_level'] ?? 'DISTRICT'));
        if (!in_array($tier, ['DIVISION', 'DISTRICT', 'UPAZILA', 'UNION'], true)) {
            $tier = 'DISTRICT';
        }

        $version = (int) Cache::get('gis:cache_version', 1);
        $scopePath = $user->isNationalScope() ? 'NATIONAL' : ($user->getAdministrativeScope()['ancestry_path'] ?? '/');
        $cacheKey = 'gis:admin_summary:v' . $version . ':' . md5(json_encode([
            $tier,
            $scopePath,
            $user->hasRole('ROLE_EXTERNAL_PARTNER'),
            $filters['division_id'] ?? null,
            $filters['district_id'] ?? null,
            $filters['upazila_id'] ?? null,
            $filters['date_from'] ?? null,
            $filters['date_to'] ?? null,
        ]));

        return Cache::remember($cacheKey, now()->addSeconds(120), function () use ($user, $tier, $filters, $scopePath) {
            $unitsQuery = AdministrativeUnit::where('is_active', true)->where('tier_level', $tier);

            if ($scopePath !== 'NATIONAL') {
                $normScope = rtrim($scopePath, '/') . '/';
                $unitsQuery->where(function ($q) use ($normScope) {
                    $q->where('ancestry_path', 'like', $normScope . '%')
                        ->orWhereRaw('? LIKE ancestry_path || ?', [$normScope, '%']);
                });
            }

            $parentId = $filters['upazila_id'] ?? $filters['district_id'] ?? $filters['division_id'] ?? null;
            if ($parentId && ($parent = AdministrativeUnit::find($parentId))) {
                $pPath = rtrim($parent->ancestry_path, '/') . '/';
                $unitsQuery->where(function ($q) use ($pPath) {
                    $q->where('ancestry_path', 'like', $pPath . '%')
                        ->orWhere('ancestry_path', rtrim($pPath, '/'));
                });
            }

            $units = $unitsQuery->orderBy('name_en')->get();

            $warehouses = Warehouse::query()->inJurisdiction($user)->where('is_active', true)->with('administrativeUnit')->get();
            $distPoints = DistributionPoint::query()->inJurisdiction($user)->where('is_active', true)->with('administrativeUnit')->get();
            $centers = ResponseCenter::query()->inJurisdiction($user)->where('is_active', true)->with('administrativeUnit')->get();
            $damages = DamageAssessment::query()->inJurisdiction($user)->with('administrativeUnit')->get();
            $allocations = ReliefAllocation::query()->inJurisdiction($user)->with('administrativeUnit')->get();
            $disasters = DisasterEvent::query()->inJurisdiction($user)->with('locations.administrativeUnit')->get();

            $canBeneficiary = $user->hasRole('ROLE_SUPER_ADMIN')
                || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
                || $user->hasPermission('gis.beneficiary_layer.view')
                || $user->hasPermission('beneficiary.household.view');

            $households = $canBeneficiary
                ? Household::query()->inJurisdiction($user)->with('administrativeUnit')->get(['id', 'administrative_unit_id', 'vulnerability_score', 'verification_status'])
                : collect();

            $rows = $units->map(function (AdministrativeUnit $u) use ($warehouses, $distPoints, $centers, $damages, $allocations, $disasters, $households, $canBeneficiary) {
                $prefix = rtrim($u->ancestry_path, '/') . '/';
                $inSubtree = fn ($item): bool => str_starts_with(rtrim((string) $item->administrativeUnit?->ancestry_path, '/') . '/', $prefix);

                $unitDamages = $damages->filter($inSubtree);
                $verifiedLossBdt = (float) $unitDamages->whereIn('verification_status', ['VERIFIED', 'APPROVED'])->sum('total_estimated_loss_bdt');
                $unitDisasters = $disasters->filter(function (DisasterEvent $d) use ($prefix) {
                    if ($d->is_national) {
                        return false;
                    }
                    return $d->locations->contains(fn ($loc) => str_starts_with(rtrim((string) $loc->administrativeUnit?->ancestry_path, '/') . '/', $prefix));
                });
                $unitHouseholds = $canBeneficiary ? $households->filter($inSubtree) : collect();

                return [
                    'administrative_unit_id' => $u->id,
                    'code' => $u->code,
                    'name_en' => $u->name_en,
                    'name_bn' => $u->name_bn,
                    'tier_level' => $u->tier_level,
                    'has_official_polygon' => !empty($u->boundary_geojson),
                    'disasters_count' => $unitDisasters->count(),
                    'warehouses_count' => $warehouses->filter($inSubtree)->count(),
                    'distribution_points_count' => $distPoints->filter($inSubtree)->count(),
                    'relief_allocations_count' => $allocations->filter($inSubtree)->count(),
                    'response_centers_count' => $centers->filter($inSubtree)->count(),
                    'damage_assessments_count' => $unitDamages->count(),
                    'verified_damage_loss_bdt' => round($verifiedLossBdt, 2),
                    'affected_population' => (int) $unitDamages->sum('affected_population'),
                    'beneficiary_households_count' => $canBeneficiary ? $unitHouseholds->count() : null,
                    'avg_vulnerability_score' => $canBeneficiary && $unitHouseholds->isNotEmpty()
                        ? round((float) $unitHouseholds->avg('vulnerability_score'), 1)
                        : null,
                ];
            })->values()->all();

            return [
                'tier_level' => $tier,
                'total_units' => count($rows),
                'items' => $rows,
            ];
        });
    }

    /**
     * Aggregated Beneficiary Vulnerability Density GeoJSON (zero PII, choropleth polygons where imported or centroids).
     */
    public function getBeneficiaryDensityGeoJson(User $user, array $filters = []): array
    {
        if (
            !$user->hasRole('ROLE_SUPER_ADMIN')
            && !$user->hasRole('ROLE_MINISTRY_EXECUTIVE')
            && !$user->hasPermission('gis.beneficiary_layer.view')
            && !$user->hasPermission('beneficiary.household.view')
        ) {
            throw new AuthorizationException('Unauthorized to view aggregated beneficiary density.');
        }

        $households = Household::query()
            ->inJurisdiction($user)
            ->with('administrativeUnit')
            ->get(['id', 'administrative_unit_id', 'vulnerability_score', 'family_member_count']);

        AuditLog::log(
            'gis.beneficiary_density.accessed',
            Household::class,
            null,
            null,
            ['household_count' => $households->count(), 'mode' => 'AGGREGATED_AREA_DENSITY'],
            $user,
            null,
            ['module' => 'gis', 'severity' => 'INFO']
        );

        $features = $households->groupBy('administrative_unit_id')->map(function ($group, $unitId) {
            $unit = $group->first()?->administrativeUnit;
            if (!$unit) {
                return null;
            }

            $geom = !empty($unit->boundary_geojson)
                ? $unit->boundary_geojson
                : (($unit->latitude !== null && $unit->longitude !== null)
                    ? ['type' => 'Point', 'coordinates' => [(float) $unit->longitude, (float) $unit->latitude]]
                    : null);

            if (!$geom) {
                return null;
            }

            return [
                'type' => 'Feature',
                'id' => 'density-' . $unit->id,
                'geometry' => $geom,
                'properties' => [
                    'administrative_unit_id' => $unit->id,
                    'code' => $unit->code,
                    'name_en' => $unit->name_en,
                    'name_bn' => $unit->name_bn,
                    'tier_level' => $unit->tier_level,
                    'household_count' => $group->count(),
                    'estimated_population' => (int) $group->sum('family_member_count'),
                    'avg_vulnerability_score' => round((float) $group->avg('vulnerability_score'), 1),
                    'high_vulnerability_count' => $group->where('vulnerability_score', '>=', 70)->count(),
                    'is_choropleth_polygon' => !empty($unit->boundary_geojson),
                ],
            ];
        })->filter()->values()->all();

        return [
            'type' => 'FeatureCollection',
            'crs' => ['type' => 'name', 'properties' => ['name' => 'EPSG:4326']],
            'count' => count($features),
            'features' => $features,
        ];
    }

    /**
     * Compute distance matrix (km) between active scoped warehouses (with stock) and active disasters.
     */
    public function getWarehouseToDisasterDistances(User $user, ?string $disasterEventId = null, int $limit = 10): array
    {
        $disasterQuery = DisasterEvent::query()
            ->inJurisdiction($user)
            ->whereNotNull('epicenter_lat')
            ->whereNotNull('epicenter_lng');

        if ($disasterEventId) {
            $disasterQuery->where('id', $disasterEventId);
        }

        $disasters = $disasterQuery->orderByDesc('declaration_date')->limit(5)->get();
        $warehouses = Warehouse::query()
            ->inJurisdiction($user)
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with(['administrativeUnit', 'inventories'])
            ->get();

        $pairs = [];
        foreach ($disasters as $disaster) {
            $ranked = $warehouses->map(function (Warehouse $w) use ($disaster) {
                $km = $this->geometryService->haversineDistanceKm(
                    (float) $disaster->epicenter_lat,
                    (float) $disaster->epicenter_lng,
                    (float) $w->latitude,
                    (float) $w->longitude
                );
                $availQty = (float) $w->inventories->sum(fn ($inv) => max(0.0, (float) $inv->current_quantity - (float) $inv->reserved_quantity));

                return [
                    'warehouse_id' => $w->id,
                    'warehouse_code' => $w->warehouse_code,
                    'warehouse_name' => $w->warehouse_name,
                    'warehouse_name_bn' => $w->warehouse_name_bn ?? $w->warehouse_name,
                    'tier' => $w->tier,
                    'available_stock_qty' => round($availQty, 2),
                    'distance_km' => $km,
                ];
            })->sortBy('distance_km')->values()->take($limit)->all();

            $pairs[] = [
                'disaster_event_id' => $disaster->id,
                'disaster_code' => $disaster->disaster_code,
                'name_en' => $disaster->name_en,
                'name_bn' => $disaster->name_bn ?? $disaster->name_en,
                'severity_level' => $disaster->severity_level,
                'epicenter' => [
                    'lat' => (float) $disaster->epicenter_lat,
                    'lng' => (float) $disaster->epicenter_lng,
                ],
                'nearest_warehouses' => $ranked,
            ];
        }

        return [
            'disaster_count' => count($pairs),
            'warehouse_count' => $warehouses->count(),
            'matrix' => $pairs,
        ];
    }

    /**
     * Find IDMS facilities, units, disasters & geofences spatially intersecting a Polygon/MultiPolygon AOI.
     */
    public function findSpatialIntersections(User $user, array $geometryInput): array
    {
        $polygon = $this->geometryService->normalizeGeometry($geometryInput);
        if (!in_array($polygon['type'], ['Polygon', 'MultiPolygon'], true)) {
            throw new \InvalidArgumentException('Spatial intersection query requires Polygon or MultiPolygon geometry.');
        }

        $areaSqKm = $this->geometryService->calculatePolygonAreaSqKm($polygon);

        $warehouses = $this->layerService->getLayerFeatures($user, 'warehouses', ['polygon' => $polygon]);
        $distPoints = $this->layerService->getLayerFeatures($user, 'distribution_points', ['polygon' => $polygon]);
        $centers = $this->layerService->getLayerFeatures($user, 'response_centers', ['polygon' => $polygon]);
        $disasters = $this->layerService->getLayerFeatures($user, 'disasters', ['polygon' => $polygon]);
        $damages = $this->layerService->getLayerFeatures($user, 'damage_assessments', ['polygon' => $polygon]);
        $geofences = $this->layerService->getLayerFeatures($user, 'geofences', ['polygon' => $polygon]);

        return [
            'aoi_area_sq_km' => $areaSqKm,
            'counts' => [
                'disasters' => $disasters['count'],
                'warehouses' => $warehouses['count'],
                'distribution_points' => $distPoints['count'],
                'response_centers' => $centers['count'],
                'damage_assessments' => $damages['count'],
                'geofences' => $geofences['count'],
            ],
            'intersecting' => [
                'disasters' => $disasters['features'],
                'warehouses' => $warehouses['features'],
                'distribution_points' => $distPoints['features'],
                'response_centers' => $centers['features'],
                'damage_assessments' => $damages['features'],
                'geofences' => $geofences['features'],
            ],
        ];
    }
}
