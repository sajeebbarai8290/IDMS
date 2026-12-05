<?php

namespace App\Modules\Reporting\Services;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Modules\Beneficiary\Models\Household;
use App\Modules\DamageAssessment\Models\DamageAssessment;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Disaster\Models\DisasterImpact;
use App\Modules\Disaster\Models\DisasterLocation;
use App\Modules\NidVerification\Models\NidVerification;
use App\Modules\Notification\Models\Alert;
use App\Modules\Project\Models\Project;
use App\Modules\Relief\Models\DistributionVoucher;
use App\Modules\Relief\Models\ReliefAllocation;
use App\Modules\Relief\Models\ReliefAllocationItem;
use App\Modules\Relief\Models\ReliefRequisition;
use App\Modules\Resource\Models\HumanResourceDeployment;
use App\Modules\Resource\Models\ResourceAllocation;
use App\Modules\Resource\Models\ResourceAsset;
use App\Modules\Response\Models\ResponseOperation;
use App\Modules\Response\Models\ResponseSituationReport;
use App\Modules\Response\Models\ResponseTask;
use App\Modules\Volunteer\Models\Volunteer;
use App\Modules\Volunteer\Models\VolunteerAttendance;
use App\Modules\Volunteer\Models\VolunteerDeployment;
use App\Modules\Warehouse\Models\Commodity;
use App\Modules\Warehouse\Models\Warehouse;
use App\Modules\Warehouse\Models\WarehouseInventory;
use App\Modules\Workflow\Models\WorkflowInstance;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Core cross-module analytics & aggregation engine for Module 15 (Reporting & Analytics).
 * Enforces 7-tier hierarchical scoping, cross-organization isolation, verified vs unverified
 * separation, missing-data detection, and Redis caching.
 */
class ReportingAggregationService
{
    public const CACHE_TTL_SECONDS = 120;

    public function __construct(
        protected ReportingScopeAndFilterService $scopeFilter
    ) {}

    /**
     * Centralized cross-module analytics dashboard across all 9 operational domains.
     */
    public function getExecutiveDashboard(User $actor, array $rawFilters = []): array
    {
        $context = $this->scopeFilter->resolveContext($actor, $rawFilters);
        $cacheKey = $this->buildCacheKey('dashboard', $actor, $context);

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($context) {
            $disasterStats = $this->aggregateDisasterStats($context);
            $beneficiaryStats = $this->aggregateBeneficiaryStats($context);
            $nidStats = $this->aggregateNidStats($context);
            $reliefStats = $this->aggregateReliefStats($context);
            $damageStats = $this->aggregateDamageStats($context);
            $resourceStats = $this->aggregateResourceStats($context);
            $warehouseStats = $this->aggregateWarehouseStats($context);
            $volunteerStats = $this->aggregateVolunteerStats($context);
            $projectStats = $this->aggregateProjectStats($context);
            $responseStats = $this->aggregateResponseStats($context);

            $completenessNotices = $this->detectCompletenessNotices(
                $disasterStats,
                $beneficiaryStats,
                $reliefStats,
                $damageStats,
                $warehouseStats,
                $projectStats
            );

            $dataSources = [
                'disaster.disaster_events & disaster.disaster_impacts',
                'beneficiary.households & beneficiary.nid_verifications',
                'logistics.relief_requisitions, logistics.relief_allocations & distribution.distribution_vouchers',
                'damage.damage_assessments & damage.damage_sector_items',
                'resource.resource_assets & resource.resource_allocations',
                'logistics.warehouses, logistics.commodities & logistics.warehouse_inventories',
                'volunteer.volunteers, volunteer.volunteer_deployments & volunteer.volunteer_attendances',
                'project.projects',
                'response.response_operations & response.response_tasks',
            ];

            return [
                'kpis' => [
                    'active_disasters' => $disasterStats['active'],
                    'total_disasters' => $disasterStats['total'],
                    'affected_population' => $disasterStats['affected_population'],
                    'affected_households' => $disasterStats['affected_households'],
                    'approved_households' => $beneficiaryStats['approved'],
                    'total_households' => $beneficiaryStats['total_households'],
                    'nid_total_requests' => $nidStats['total_requests'],
                    'nid_verified_total' => $nidStats['verified_count'],
                    'nid_verification_rate_pct' => $nidStats['verification_rate_pct'],
                    'relief_distributed_qty' => $reliefStats['total_distributed_qty'],
                    'relief_distribution_pct' => $reliefStats['distribution_progress_pct'],
                    'verified_damage_loss_bdt' => $damageStats['verified_estimated_loss_bdt'],
                    'unverified_damage_loss_bdt' => $damageStats['unverified_estimated_loss_bdt'],
                    'available_resources' => $resourceStats['available'],
                    'warehouse_available_stock' => $warehouseStats['available_stock_qty'],
                    'active_volunteers_deployed' => $volunteerStats['active_deployments'],
                    'ongoing_projects' => $projectStats['ongoing'],
                    'avg_project_progress_pct' => $projectStats['avg_physical_progress_pct'],
                    'active_response_operations' => $responseStats['active_or_ongoing'],
                ],
                'modules' => [
                    'disaster' => $disasterStats,
                    'beneficiary' => $beneficiaryStats,
                    'nid' => $nidStats,
                    'relief' => $reliefStats,
                    'damage' => $damageStats,
                    'resource' => $resourceStats,
                    'warehouse' => $warehouseStats,
                    'volunteer' => $volunteerStats,
                    'project' => $projectStats,
                    'response' => $responseStats,
                ],
                'completeness_notices' => $completenessNotices,
                'metadata' => $this->scopeFilter->buildMetadataPayload(
                    $context,
                    $dataSources,
                    $completenessNotices,
                    'Metrics are strictly scoped to the requesting officer jurisdiction and organization. Damage loss figures explicitly separate verified/approved D-Forms from unverified/draft estimates.'
                ),
            ];
        });
    }

    /**
     * Geographical rollup across Division, District, Upazila, or Union tiers.
     */
    public function getGeographicalAnalytics(User $actor, array $rawFilters = []): array
    {
        $context = $this->scopeFilter->resolveContext($actor, $rawFilters);
        $tierLevel = strtoupper((string) ($rawFilters['tier_level'] ?? 'DISTRICT'));
        if (!in_array($tierLevel, ['DIVISION', 'DISTRICT', 'UPAZILA', 'UNION'], true)) {
            $tierLevel = 'DISTRICT';
        }

        $cacheKey = $this->buildCacheKey("geo:{$tierLevel}", $actor, $context);

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($context, $tierLevel) {
            $units = $this->scopeFilter->getScopedUnits($context, $tierLevel);

            // Load lightweight unit ancestry lookup instead of loading full transactional datasets into PHP memory
            $adminMap = AdministrativeUnit::query()->pluck('ancestry_path', 'id');

            $hhTable = (new Household())->getTable();
            $allocTable = (new ReliefAllocation())->getTable();
            $itemTable = (new ReliefAllocationItem())->getTable();
            $voucherTable = (new DistributionVoucher())->getTable();

            // 1. Database-level aggregations grouped by administrative_unit_id
            $householdAgg = $this->scopedHouseholdsQuery($context)
                ->selectRaw(
                    "{$hhTable}.administrative_unit_id as unit_id, " .
                    "COUNT(*) as total_cnt, " .
                    "SUM(CASE WHEN {$hhTable}.verification_status = 'APPROVED' THEN 1 ELSE 0 END) as approved_cnt, " .
                    "SUM(CASE WHEN {$hhTable}.vulnerability_score >= 60 THEN 1 ELSE 0 END) as vulnerable_cnt, " .
                    "SUM(CASE WHEN {$hhTable}.is_female_headed THEN 1 ELSE 0 END) as female_cnt, " .
                    "SUM(CASE WHEN {$hhTable}.has_disabled THEN 1 ELSE 0 END) as disabled_cnt, " .
                    "SUM(CASE WHEN {$hhTable}.is_displaced THEN 1 ELSE 0 END) as displaced_cnt"
                )
                ->groupBy("{$hhTable}.administrative_unit_id")
                ->get();

            $reqCounts = $this->scopedRequisitionsQuery($context)
                ->selectRaw('administrative_unit_id as unit_id, COUNT(*) as cnt')
                ->groupBy('administrative_unit_id')
                ->pluck('cnt', 'unit_id');

            $allocCounts = $this->scopedAllocationsQuery($context)
                ->selectRaw("{$allocTable}.administrative_unit_id as unit_id, COUNT(*) as cnt")
                ->groupBy("{$allocTable}.administrative_unit_id")
                ->pluck('cnt', 'unit_id');

            $allocItemAgg = $this->scopedAllocationsQuery($context)
                ->join("{$itemTable} as agg_item", 'agg_item.relief_allocation_id', '=', "{$allocTable}.id")
                ->selectRaw("{$allocTable}.administrative_unit_id as unit_id, COALESCE(SUM(agg_item.quantity_allocated), 0) as qty_alloc, COALESCE(SUM(agg_item.quantity_distributed), 0) as qty_dist")
                ->groupBy("{$allocTable}.administrative_unit_id")
                ->get();

            $voucherCounts = $this->scopedVouchersQuery($context)
                ->where("{$voucherTable}.is_voided", false)
                ->join("{$hhTable} as agg_hh", 'agg_hh.id', '=', "{$voucherTable}.household_id")
                ->selectRaw('agg_hh.administrative_unit_id as unit_id, COUNT(*) as cnt')
                ->groupBy('agg_hh.administrative_unit_id')
                ->pluck('cnt', 'unit_id');

            $reportableStatuses = DamageAssessment::REPORTABLE_STATUSES;
            $statusPlaceholders = implode(',', array_fill(0, count($reportableStatuses), '?'));
            $damageBindings = array_merge(
                $reportableStatuses,
                $reportableStatuses,
                $reportableStatuses,
                $reportableStatuses,
                $reportableStatuses
            );
            $damageAgg = $this->scopedDamageQuery($context)
                ->selectRaw(
                    "administrative_unit_id as unit_id, " .
                    "SUM(CASE WHEN verification_status IN ({$statusPlaceholders}) THEN 1 ELSE 0 END) as verified_cnt, " .
                    "SUM(CASE WHEN verification_status NOT IN ({$statusPlaceholders}) OR verification_status IS NULL THEN 1 ELSE 0 END) as unverified_cnt, " .
                    "COALESCE(SUM(CASE WHEN verification_status IN ({$statusPlaceholders}) THEN affected_households ELSE 0 END), 0) as verified_aff_hh, " .
                    "COALESCE(SUM(CASE WHEN verification_status IN ({$statusPlaceholders}) THEN total_estimated_loss_bdt ELSE 0 END), 0) as verified_loss, " .
                    "COALESCE(SUM(CASE WHEN verification_status NOT IN ({$statusPlaceholders}) OR verification_status IS NULL THEN total_estimated_loss_bdt ELSE 0 END), 0) as unverified_loss",
                    $damageBindings
                )
                ->groupBy('administrative_unit_id')
                ->get();

            $warehouseCounts = $this->scopeFilter->applyAdminUnitScope(Warehouse::query()->where('is_active', true), $context)
                ->selectRaw('administrative_unit_id as unit_id, COUNT(*) as cnt')
                ->groupBy('administrative_unit_id')
                ->pluck('cnt', 'unit_id');

            $projectCounts = $this->scopedProjectsQuery($context)
                ->selectRaw('administrative_unit_id as unit_id, COUNT(*) as cnt')
                ->groupBy('administrative_unit_id')
                ->pluck('cnt', 'unit_id');

            $operationCounts = $this->scopedResponseOperationsQuery($context)
                ->selectRaw('administrative_unit_id as unit_id, COUNT(*) as cnt')
                ->groupBy('administrative_unit_id')
                ->pluck('cnt', 'unit_id');

            $volunteerCounts = $this->scopedVolunteersQuery($context)
                ->selectRaw('administrative_unit_id as unit_id, COUNT(*) as cnt')
                ->groupBy('administrative_unit_id')
                ->pluck('cnt', 'unit_id');

            $disasterLocationsTable = DB::getDriverName() === 'pgsql' ? 'disaster.disaster_locations' : 'disaster_locations';
            $disasterLocRows = DB::table($disasterLocationsTable)
                ->when($context['disaster_event_id'], fn ($q, $id) => $q->where('disaster_event_id', $id))
                ->select(['disaster_event_id', 'administrative_unit_id'])
                ->distinct()
                ->get();

            // Index target units by normalized ancestry_path for O(U) hierarchical rollup
            $unitBuckets = [];
            $disasterSetsByPath = [];
            foreach ($units as $unit) {
                $pathKey = rtrim((string) $unit->ancestry_path, '/') . '/';
                $unitBuckets[$pathKey] = [
                    'unit' => $unit,
                    'households_total' => 0,
                    'households_approved' => 0,
                    'vulnerable_households' => 0,
                    'female_headed_households' => 0,
                    'disabled_households' => 0,
                    'displaced_households' => 0,
                    'relief_requisitions' => 0,
                    'relief_allocations' => 0,
                    'relief_qty_allocated' => 0.0,
                    'relief_qty_distributed' => 0.0,
                    'vouchers_issued' => 0,
                    'verified_damage_assessments' => 0,
                    'unverified_damage_assessments' => 0,
                    'verified_affected_households' => 0,
                    'verified_damage_loss_bdt' => 0.0,
                    'unverified_damage_loss_bdt' => 0.0,
                    'warehouses_count' => 0,
                    'projects_count' => 0,
                    'response_operations_count' => 0,
                    'volunteers_count' => 0,
                ];
                $disasterSetsByPath[$pathKey] = [];
            }

            $matchingTargetPaths = function (?string $recordUnitId) use ($adminMap, $unitBuckets): array {
                if (!$recordUnitId || empty($adminMap[$recordUnitId])) {
                    return [];
                }
                $segments = array_values(array_filter(explode('/', trim((string) $adminMap[$recordUnitId], '/'))));
                $matched = [];
                $prefix = '/';
                foreach ($segments as $seg) {
                    $prefix .= $seg . '/';
                    if (isset($unitBuckets[$prefix])) {
                        $matched[] = $prefix;
                    }
                }
                return $matched;
            };

            foreach ($disasterLocRows as $dl) {
                foreach ($matchingTargetPaths($dl->administrative_unit_id) as $pathKey) {
                    $disasterSetsByPath[$pathKey][$dl->disaster_event_id] = true;
                }
            }

            foreach ($householdAgg as $agg) {
                foreach ($matchingTargetPaths($agg->unit_id) as $pathKey) {
                    $unitBuckets[$pathKey]['households_total'] += (int) $agg->total_cnt;
                    $unitBuckets[$pathKey]['households_approved'] += (int) $agg->approved_cnt;
                    $unitBuckets[$pathKey]['vulnerable_households'] += (int) $agg->vulnerable_cnt;
                    $unitBuckets[$pathKey]['female_headed_households'] += (int) $agg->female_cnt;
                    $unitBuckets[$pathKey]['disabled_households'] += (int) $agg->disabled_cnt;
                    $unitBuckets[$pathKey]['displaced_households'] += (int) $agg->displaced_cnt;
                }
            }

            foreach ($reqCounts as $unitId => $cnt) {
                foreach ($matchingTargetPaths((string) $unitId) as $pathKey) {
                    $unitBuckets[$pathKey]['relief_requisitions'] += (int) $cnt;
                }
            }

            foreach ($allocCounts as $unitId => $cnt) {
                foreach ($matchingTargetPaths((string) $unitId) as $pathKey) {
                    $unitBuckets[$pathKey]['relief_allocations'] += (int) $cnt;
                }
            }

            foreach ($allocItemAgg as $agg) {
                foreach ($matchingTargetPaths($agg->unit_id) as $pathKey) {
                    $unitBuckets[$pathKey]['relief_qty_allocated'] += (float) $agg->qty_alloc;
                    $unitBuckets[$pathKey]['relief_qty_distributed'] += (float) $agg->qty_dist;
                }
            }

            foreach ($voucherCounts as $unitId => $cnt) {
                foreach ($matchingTargetPaths((string) $unitId) as $pathKey) {
                    $unitBuckets[$pathKey]['vouchers_issued'] += (int) $cnt;
                }
            }

            foreach ($damageAgg as $agg) {
                foreach ($matchingTargetPaths($agg->unit_id) as $pathKey) {
                    $unitBuckets[$pathKey]['verified_damage_assessments'] += (int) $agg->verified_cnt;
                    $unitBuckets[$pathKey]['unverified_damage_assessments'] += (int) $agg->unverified_cnt;
                    $unitBuckets[$pathKey]['verified_affected_households'] += (int) $agg->verified_aff_hh;
                    $unitBuckets[$pathKey]['verified_damage_loss_bdt'] += (float) $agg->verified_loss;
                    $unitBuckets[$pathKey]['unverified_damage_loss_bdt'] += (float) $agg->unverified_loss;
                }
            }

            foreach ($warehouseCounts as $unitId => $cnt) {
                foreach ($matchingTargetPaths((string) $unitId) as $pathKey) {
                    $unitBuckets[$pathKey]['warehouses_count'] += (int) $cnt;
                }
            }

            foreach ($projectCounts as $unitId => $cnt) {
                foreach ($matchingTargetPaths((string) $unitId) as $pathKey) {
                    $unitBuckets[$pathKey]['projects_count'] += (int) $cnt;
                }
            }

            foreach ($operationCounts as $unitId => $cnt) {
                foreach ($matchingTargetPaths((string) $unitId) as $pathKey) {
                    $unitBuckets[$pathKey]['response_operations_count'] += (int) $cnt;
                }
            }

            foreach ($volunteerCounts as $unitId => $cnt) {
                foreach ($matchingTargetPaths((string) $unitId) as $pathKey) {
                    $unitBuckets[$pathKey]['volunteers_count'] += (int) $cnt;
                }
            }

            $rows = [];
            $heatmapPoints = [];
            $missingCoordinateUnits = 0;

            foreach ($unitBuckets as $pathKey => $b) {
                $unit = $b['unit'];
                $qtyAllocated = round($b['relief_qty_allocated'], 2);
                $qtyDistributed = round($b['relief_qty_distributed'], 2);
                $coveragePct = $qtyAllocated > 0 ? round(($qtyDistributed / $qtyAllocated) * 100, 2) : 0.0;
                $verifiedLoss = round($b['verified_damage_loss_bdt'], 2);
                $disastersCount = count($disasterSetsByPath[$pathKey] ?? []);

                $row = [
                    'administrative_unit_id' => $unit->id,
                    'code' => $unit->code,
                    'name_en' => $unit->name_en,
                    'name_bn' => $unit->name_bn,
                    'tier_level' => $unit->tier_level,
                    'ancestry_path' => $unit->ancestry_path,
                    'latitude' => $unit->latitude !== null ? (float) $unit->latitude : null,
                    'longitude' => $unit->longitude !== null ? (float) $unit->longitude : null,
                    'disasters_count' => $disastersCount,
                    'households_total' => $b['households_total'],
                    'households_approved' => $b['households_approved'],
                    'vulnerable_households' => $b['vulnerable_households'],
                    'female_headed_households' => $b['female_headed_households'],
                    'disabled_households' => $b['disabled_households'],
                    'displaced_households' => $b['displaced_households'],
                    'relief_requisitions' => $b['relief_requisitions'],
                    'relief_allocations' => $b['relief_allocations'],
                    'relief_qty_allocated' => $qtyAllocated,
                    'relief_qty_distributed' => $qtyDistributed,
                    'relief_coverage_pct' => $coveragePct,
                    'vouchers_issued' => $b['vouchers_issued'],
                    'verified_damage_assessments' => $b['verified_damage_assessments'],
                    'unverified_damage_assessments' => $b['unverified_damage_assessments'],
                    'verified_affected_households' => $b['verified_affected_households'],
                    'verified_damage_loss_bdt' => $verifiedLoss,
                    'unverified_damage_loss_bdt' => round($b['unverified_damage_loss_bdt'], 2),
                    'warehouses_count' => $b['warehouses_count'],
                    'projects_count' => $b['projects_count'],
                    'response_operations_count' => $b['response_operations_count'],
                    'volunteers_count' => $b['volunteers_count'],
                ];

                $rows[] = $row;

                if ($row['latitude'] !== null && $row['longitude'] !== null) {
                    $heatmapPoints[] = [
                        'administrative_unit_id' => $unit->id,
                        'name_en' => $unit->name_en,
                        'name_bn' => $unit->name_bn,
                        'tier_level' => $unit->tier_level,
                        'latitude' => $row['latitude'],
                        'longitude' => $row['longitude'],
                        'verified_damage_loss_bdt' => $verifiedLoss,
                        'vulnerable_households' => $b['vulnerable_households'],
                        'relief_coverage_pct' => $coveragePct,
                        'disasters_count' => $disastersCount,
                    ];
                } else {
                    $missingCoordinateUnits++;
                }
            }

            // Normalize heat intensity [0.15 .. 1.0]
            $maxLoss = max(1.0, (float) collect($heatmapPoints)->max('verified_damage_loss_bdt'));
            $maxVuln = max(1, (int) collect($heatmapPoints)->max('vulnerable_households'));
            foreach ($heatmapPoints as &$pt) {
                $lossRatio = $pt['verified_damage_loss_bdt'] / $maxLoss;
                $vulnRatio = $pt['vulnerable_households'] / $maxVuln;
                $pt['intensity'] = round(min(1.0, max(0.15, ($lossRatio * 0.6) + ($vulnRatio * 0.4))), 3);
            }
            unset($pt);

            $completenessNotices = [];
            if ($missingCoordinateUnits > 0) {
                $completenessNotices[] = [
                    'code' => 'MISSING_UNIT_COORDINATES',
                    'severity' => 'WARNING',
                    'count' => $missingCoordinateUnits,
                    'message_en' => "{$missingCoordinateUnits} administrative units lack centroid coordinates and are excluded from the GIS heatmap layer.",
                    'message_bn' => "{$missingCoordinateUnits}টি প্রশাসনিক ইউনিটের স্থানাঙ্ক অনুপস্থিত থাকায় জিআইএস হিটম্যাপে প্রদর্শিত হয়নি।",
                ];
            }

            return [
                'tier_level' => $tierLevel,
                'rows' => $rows,
                'heatmap_points' => $heatmapPoints,
                'totals' => [
                    'units_count' => count($rows),
                    'households_total' => collect($rows)->sum('households_total'),
                    'vulnerable_households' => collect($rows)->sum('vulnerable_households'),
                    'relief_qty_allocated' => round((float) collect($rows)->sum('relief_qty_allocated'), 2),
                    'relief_qty_distributed' => round((float) collect($rows)->sum('relief_qty_distributed'), 2),
                    'verified_damage_loss_bdt' => round((float) collect($rows)->sum('verified_damage_loss_bdt'), 2),
                    'unverified_damage_loss_bdt' => round((float) collect($rows)->sum('unverified_damage_loss_bdt'), 2),
                ],
                'metadata' => $this->scopeFilter->buildMetadataPayload(
                    $context,
                    [
                        'core.administrative_units',
                        'disaster.disaster_locations',
                        'beneficiary.households',
                        'logistics.relief_allocations & distribution.distribution_vouchers',
                        'damage.damage_assessments',
                        'project.projects',
                        'response.response_operations',
                    ],
                    $completenessNotices,
                    'Downward hierarchical rollup computed via materialized ancestry_path prefixes.'
                ),
            ];
        });
    }

    /**
     * Time-based analytics (Daily, Weekly, Monthly, Quarterly, Annual, Custom)
     * plus period-over-period historical comparison.
     */
    public function getTimeBasedAnalytics(User $actor, array $rawFilters = []): array
    {
        $context = $this->scopeFilter->resolveContext($actor, $rawFilters);
        $granularity = strtoupper((string) ($rawFilters['time_granularity'] ?? 'MONTHLY'));
        if (!in_array($granularity, ['DAILY', 'WEEKLY', 'MONTHLY', 'QUARTERLY', 'ANNUAL', 'CUSTOM'], true)) {
            $granularity = 'MONTHLY';
        }

        // Default comparison window if dates are omitted
        $end = !empty($context['date_to']) ? Carbon::parse($context['date_to'])->endOfDay() : now()->endOfDay();
        $start = !empty($context['date_from'])
            ? Carbon::parse($context['date_from'])->startOfDay()
            : match ($granularity) {
                'DAILY' => $end->copy()->subDays(13)->startOfDay(),
                'WEEKLY' => $end->copy()->subWeeks(11)->startOfWeek(),
                'QUARTERLY' => $end->copy()->subMonths(11)->startOfQuarter(),
                'ANNUAL' => $end->copy()->subYears(4)->startOfYear(),
                default => $end->copy()->subMonths(5)->startOfMonth(),
            };

        $periodDays = max(1, (int) $start->diffInDays($end) + 1);
        $prevEnd = $start->copy()->subSecond();
        $prevStart = $prevEnd->copy()->subDays($periodDays - 1)->startOfDay();

        $cacheKey = $this->buildCacheKey("time:{$granularity}:{$start->toDateString()}:{$end->toDateString()}", $actor, $context);

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($context, $granularity, $start, $end, $prevStart, $prevEnd) {
            $disasters = $this->scopedDisastersQuery($context)
                ->whereBetween('declaration_date', [$prevStart, $end])
                ->get(['id', 'declaration_date', 'severity_level']);

            $households = $this->scopedHouseholdsQuery($context)
                ->whereBetween('created_at', [$prevStart, $end])
                ->get(['id', 'created_at', 'verification_status']);

            $vouchers = $this->scopedVouchersQuery($context)
                ->where('is_voided', false)
                ->whereBetween('distributed_at', [$prevStart, $end])
                ->get(['id', 'distributed_at', 'quantity_disbursed']);

            $assessments = $this->scopedDamageQuery($context)
                ->whereBetween('assessment_date', [$prevStart->toDateString(), $end->toDateString()])
                ->get(['id', 'assessment_date', 'verification_status', 'total_estimated_loss_bdt']);

            $projects = $this->scopedProjectsQuery($context)
                ->whereBetween('start_date', [$prevStart->toDateString(), $end->toDateString()])
                ->get(['id', 'start_date', 'approved_budget_bdt']);

            $operations = $this->scopedResponseOperationsQuery($context)
                ->whereBetween('start_date', [$prevStart->toDateString(), $end->toDateString()])
                ->get(['id', 'start_date', 'status']);

            // Build time-series buckets for current window
            $buckets = $this->buildTimeBuckets($start, $end, $granularity);
            foreach ($buckets as &$bucket) {
                $bStart = $bucket['start'];
                $bEnd = $bucket['end'];

                $bDisasters = $disasters->filter(fn ($r) => $this->inRange($r->declaration_date, $bStart, $bEnd));
                $bHouseholds = $households->filter(fn ($r) => $this->inRange($r->created_at, $bStart, $bEnd));
                $bVouchers = $vouchers->filter(fn ($r) => $this->inRange($r->distributed_at, $bStart, $bEnd));
                $bAssessments = $assessments->filter(fn ($r) => $this->inRange($r->assessment_date, $bStart, $bEnd));
                $bVerifiedAssessments = $bAssessments->filter(fn ($r) => in_array($r->verification_status, DamageAssessment::REPORTABLE_STATUSES, true));
                $bProjects = $projects->filter(fn ($r) => $this->inRange($r->start_date, $bStart, $bEnd));
                $bOps = $operations->filter(fn ($r) => $this->inRange($r->start_date, $bStart, $bEnd));

                $bucket['disasters_count'] = $bDisasters->count();
                $bucket['households_registered'] = $bHouseholds->count();
                $bucket['vouchers_issued'] = $bVouchers->count();
                $bucket['relief_qty_distributed'] = round((float) $bVouchers->sum('quantity_disbursed'), 2);
                $bucket['verified_damage_assessments'] = $bVerifiedAssessments->count();
                $bucket['verified_damage_loss_bdt'] = round((float) $bVerifiedAssessments->sum('total_estimated_loss_bdt'), 2);
                $bucket['projects_started'] = $bProjects->count();
                $bucket['response_operations_started'] = $bOps->count();

                unset($bucket['start'], $bucket['end']);
            }
            unset($bucket);

            // Historical comparison (Current window vs Previous equivalent window)
            $currentStats = $this->summarizeWindow($disasters, $households, $vouchers, $assessments, $projects, $operations, $start, $end);
            $previousStats = $this->summarizeWindow($disasters, $households, $vouchers, $assessments, $projects, $operations, $prevStart, $prevEnd);

            $comparisons = [];
            foreach ($currentStats as $metric => $currVal) {
                $prevVal = $previousStats[$metric] ?? 0;
                $delta = round($currVal - $prevVal, 2);
                $pctChange = $prevVal > 0
                    ? round((($currVal - $prevVal) / $prevVal) * 100, 2)
                    : ($currVal > 0 ? 100.0 : 0.0);

                $comparisons[$metric] = [
                    'current' => $currVal,
                    'previous' => $prevVal,
                    'delta' => $delta,
                    'pct_change' => $pctChange,
                ];
            }

            return [
                'granularity' => $granularity,
                'current_period' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
                'previous_period' => ['from' => $prevStart->toDateString(), 'to' => $prevEnd->toDateString()],
                'series' => $buckets,
                'historical_comparison' => $comparisons,
                'metadata' => $this->scopeFilter->buildMetadataPayload(
                    $context,
                    [
                        'disaster.disaster_events',
                        'beneficiary.households',
                        'distribution.distribution_vouchers',
                        'damage.damage_assessments',
                        'project.projects',
                        'response.response_operations',
                    ],
                    [],
                    "Time-series aggregated at {$granularity} granularity with symmetric previous-period historical comparison."
                ),
            ];
        });
    }

    public function aggregateDisasterStats(array $context): array
    {
        $events = $this->scopedDisastersQuery($context)
            ->with(['category:id,code,name_en,name_bn', 'impact'])
            ->get();

        $activePhases = [
            DisasterEvent::PHASE_REPORTED,
            DisasterEvent::PHASE_UNDER_ASSESSMENT,
            DisasterEvent::PHASE_VERIFIED,
            DisasterEvent::PHASE_ACTIVE,
            DisasterEvent::PHASE_RESPONSE_ONGOING,
        ];

        $missingImpact = $events->filter(fn ($e) => $e->impact === null)->count();

        $activeEvents = $events->whereIn('lifecycle_phase', $activePhases);

        return [
            'total' => $events->count(),
            'active' => $activeEvents->count(),
            'emergency_declared' => $events->where('is_emergency_declared', true)->count(),
            'verified_or_beyond' => $events->whereIn('lifecycle_phase', [
                DisasterEvent::PHASE_VERIFIED,
                DisasterEvent::PHASE_ACTIVE,
                DisasterEvent::PHASE_RESPONSE_ONGOING,
                DisasterEvent::PHASE_RECOVERY,
                DisasterEvent::PHASE_CLOSED,
            ])->count(),
            'affected_population' => (int) $events->sum(fn ($e) => $e->impact?->affected_population ?? 0),
            'affected_households' => (int) $events->sum(fn ($e) => $e->impact?->affected_households ?? 0),
            'total_economic_loss_bdt' => round((float) $events->sum(fn ($e) => $e->impact?->total_economic_loss_bdt ?? 0), 2),
            'missing_impact_summary_count' => $missingImpact,
            'by_severity' => $events->groupBy('severity_level')->map->count()->toArray(),
            'by_lifecycle' => $events->groupBy('lifecycle_phase')->map->count()->toArray(),
            'by_type' => $events->groupBy('disaster_type')->map->count()->toArray(),
            'active_events_preview' => $activeEvents->sortByDesc('declaration_date')->take(5)->values()->map(fn ($e) => [
                'id' => $e->id,
                'disaster_code' => $e->disaster_code,
                'name_en' => $e->name_en,
                'name_bn' => $e->name_bn,
                'disaster_type' => $e->disaster_type,
                'severity_level' => $e->severity_level,
                'lifecycle_phase' => $e->lifecycle_phase,
                'is_emergency_declared' => (bool) $e->is_emergency_declared,
                'declaration_date' => $e->declaration_date?->toDateString(),
                'affected_population' => (int) ($e->impact?->affected_population ?? 0),
                'epicenter_lat' => $e->epicenter_lat !== null ? (float) $e->epicenter_lat : null,
                'epicenter_lng' => $e->epicenter_lng !== null ? (float) $e->epicenter_lng : null,
            ])->all(),
        ];
    }

    public function aggregateNidStats(array $context): array
    {
        $query = NidVerification::query();
        $this->scopeFilter->applyAdminUnitScope($query, $context);
        $this->scopeFilter->applyDateRange($query, $context, 'created_at', true);

        $rows = $query->get([
            'id',
            'verification_status',
            'provider_code',
            'manual_override',
            'is_mock',
        ]);

        $total = $rows->count();
        $verified = $rows->where('verification_status', NidVerification::STATUS_VERIFIED)->count();
        $pending = $rows->where('verification_status', NidVerification::STATUS_PENDING)->count();
        $processing = $rows->where('verification_status', NidVerification::STATUS_PROCESSING)->count();
        $failed = $rows->where('verification_status', NidVerification::STATUS_FAILED)->count();
        $manualReview = $rows->where('verification_status', NidVerification::STATUS_MANUAL_REVIEW_REQUIRED)->count();
        $manualOverride = $rows->where('manual_override', true)->count();

        return [
            'total_requests' => $total,
            'verified_count' => $verified,
            'pending_count' => $pending,
            'processing_count' => $processing,
            'failed_count' => $failed,
            'manual_review_required_count' => $manualReview,
            'manual_override_count' => $manualOverride,
            'verification_rate_pct' => $total > 0 ? round(($verified / $total) * 100, 2) : 0.0,
            'by_status' => $rows->groupBy('verification_status')->map->count()->toArray(),
            'by_provider' => $rows->groupBy(fn ($r) => $r->provider_code ?: 'UNKNOWN')->map->count()->toArray(),
        ];
    }

    public function aggregateBeneficiaryStats(array $context): array
    {
        $households = $this->scopedHouseholdsQuery($context)->get([
            'id',
            'verification_status',
            'nid_verified',
            'family_member_count',
            'vulnerability_score',
            'income_category',
            'is_female_headed',
            'has_elderly',
            'has_disabled',
            'has_children_infants',
            'has_pregnant_lactating',
            'is_displaced',
            'latitude',
            'longitude',
        ]);

        $total = $households->count();

        return [
            'total_households' => $total,
            'total_members' => (int) $households->sum('family_member_count'),
            'approved' => $households->where('verification_status', 'APPROVED')->count(),
            'pending_or_draft' => $households->whereIn('verification_status', ['DRAFT', 'PENDING_VERIFICATION', 'FIELD_VERIFIED'])->count(),
            'rejected' => $households->where('verification_status', 'REJECTED')->count(),
            'nid_verified_count' => $households->where('nid_verified', true)->count(),
            'unverified_nid_count' => $households->where('nid_verified', false)->count(),
            'missing_coordinates_count' => $households->filter(fn ($h) => $h->latitude === null || $h->longitude === null)->count(),
            'avg_vulnerability_score' => $total > 0 ? round((float) $households->avg('vulnerability_score'), 2) : 0.0,
            'high_vulnerability_count' => $households->filter(fn ($h) => (float) $h->vulnerability_score >= 60)->count(),
            'female_headed_count' => $households->where('is_female_headed', true)->count(),
            'elderly_count' => $households->where('has_elderly', true)->count(),
            'disabled_count' => $households->where('has_disabled', true)->count(),
            'children_infants_count' => $households->where('has_children_infants', true)->count(),
            'pregnant_lactating_count' => $households->where('has_pregnant_lactating', true)->count(),
            'displaced_count' => $households->where('is_displaced', true)->count(),
            'by_income_category' => $households->groupBy('income_category')->map->count()->toArray(),
            'by_verification_status' => $households->groupBy('verification_status')->map->count()->toArray(),
        ];
    }

    public function aggregateReliefStats(array $context): array
    {
        $requisitions = $this->scopedRequisitionsQuery($context)->get(['id', 'status', 'priority', 'estimated_beneficiaries']);
        $allocations = $this->scopedAllocationsQuery($context)
            ->with('items:id,relief_allocation_id,commodity_id,quantity_allocated,quantity_distributed,quantity_cancelled')
            ->get(['id', 'status']);
        $vouchers = $this->scopedVouchersQuery($context)
            ->get(['id', 'household_id', 'quantity_disbursed', 'verified_by_tag_officer', 'is_voided']);

        $totalAllocated = (float) $allocations->sum(fn ($a) => $a->items->sum('quantity_allocated'));
        $totalDistributed = (float) $allocations->sum(fn ($a) => $a->items->sum('quantity_distributed'));
        $activeVouchers = $vouchers->where('is_voided', false);

        return [
            'total_requisitions' => $requisitions->count(),
            'pending_requisitions' => $requisitions->whereIn('status', [
                ReliefRequisition::STATUS_SUBMITTED,
                ReliefRequisition::STATUS_UNDER_REVIEW,
            ])->count(),
            'approved_requisitions' => $requisitions->whereIn('status', [
                ReliefRequisition::STATUS_APPROVED,
                ReliefRequisition::STATUS_PARTIALLY_APPROVED,
                ReliefRequisition::STATUS_COMPLETED,
            ])->count(),
            'total_allocations' => $allocations->count(),
            'sanctioned_or_dispatched_allocations' => $allocations->whereIn('status', [
                ReliefAllocation::STATUS_SANCTIONED,
                ReliefAllocation::STATUS_DISPATCHED,
                ReliefAllocation::STATUS_PARTIALLY_DISTRIBUTED,
                ReliefAllocation::STATUS_COMPLETED,
            ])->count(),
            'total_allocated_qty' => round($totalAllocated, 2),
            'total_distributed_qty' => round($totalDistributed, 2),
            'distribution_progress_pct' => $totalAllocated > 0 ? round(($totalDistributed / $totalAllocated) * 100, 2) : 0.0,
            'vouchers_issued' => $activeVouchers->count(),
            'vouchers_verified_by_tag_officer' => $activeVouchers->whereNotNull('verified_by_tag_officer')->count(),
            'vouchers_unverified_count' => $activeVouchers->whereNull('verified_by_tag_officer')->count(),
            'unique_households_served' => $activeVouchers->pluck('household_id')->unique()->count(),
            'by_requisition_status' => $requisitions->groupBy('status')->map->count()->toArray(),
            'by_allocation_status' => $allocations->groupBy('status')->map->count()->toArray(),
        ];
    }

    public function aggregateDamageStats(array $context): array
    {
        $assessments = $this->scopedDamageQuery($context)->get([
            'id',
            'verification_status',
            'severity_level',
            'affected_households',
            'affected_population',
            'displaced_population',
            'deaths_count',
            'injured_count',
            'missing_count',
            'total_fully_damaged',
            'total_partially_damaged',
            'total_minor_damaged',
            'total_estimated_loss_bdt',
            'latitude',
            'longitude',
        ]);

        $verified = $assessments->filter(fn ($a) => in_array($a->verification_status, DamageAssessment::REPORTABLE_STATUSES, true));
        $unverified = $assessments->filter(fn ($a) => !in_array($a->verification_status, DamageAssessment::REPORTABLE_STATUSES, true));

        return [
            'total_assessments' => $assessments->count(),
            'verified_assessments_count' => $verified->count(),
            'unverified_estimates_count' => $unverified->count(),
            'verified_affected_households' => (int) $verified->sum('affected_households'),
            'verified_affected_population' => (int) $verified->sum('affected_population'),
            'verified_deaths' => (int) $verified->sum('deaths_count'),
            'verified_injured' => (int) $verified->sum('injured_count'),
            'verified_missing' => (int) $verified->sum('missing_count'),
            'verified_fully_damaged' => (int) $verified->sum('total_fully_damaged'),
            'verified_partially_damaged' => (int) $verified->sum('total_partially_damaged'),
            'verified_estimated_loss_bdt' => round((float) $verified->sum('total_estimated_loss_bdt'), 2),
            'unverified_estimated_loss_bdt' => round((float) $unverified->sum('total_estimated_loss_bdt'), 2),
            'missing_coordinates_count' => $assessments->filter(fn ($a) => $a->latitude === null || $a->longitude === null)->count(),
            'by_verification_status' => $assessments->groupBy('verification_status')->map->count()->toArray(),
            'by_severity' => $verified->groupBy('severity_level')->map->count()->toArray(),
        ];
    }

    public function aggregateResourceStats(array $context): array
    {
        $assetsQuery = $this->scopeFilter->applyAdminUnitScope(ResourceAsset::query()->where('is_active', true), $context);
        $this->scopeFilter->applyOrganizationFilter($assetsQuery, $context, 'owning_organization', 'created_by');
        $this->scopeFilter->applyDateRange($assetsQuery, $context, 'created_at', true);
        $assets = $assetsQuery->get(['id', 'status', 'asset_type', 'acquisition_value_bdt']);

        $allocQuery = $this->scopeFilter->applyAdminUnitScope(ResourceAllocation::query(), $context);
        $this->scopeFilter->applyDisasterFilters($allocQuery, $context);
        $allocations = $allocQuery->get(['id', 'status']);

        $hrQuery = $this->scopeFilter->applyAdminUnitScope(HumanResourceDeployment::query(), $context);
        $this->scopeFilter->applyDisasterFilters($hrQuery, $context);
        $hrCount = $hrQuery->whereIn('availability_status', HumanResourceDeployment::ACTIVE_STATUSES)->count();

        return [
            'total_assets' => $assets->count(),
            'available' => $assets->where('status', ResourceAsset::STATUS_AVAILABLE)->count(),
            'assigned_or_in_use' => $assets->filter(fn ($a) => in_array($a->status, [
                ResourceAsset::STATUS_ASSIGNED,
                ResourceAsset::STATUS_IN_USE,
                ResourceAsset::STATUS_DEPLOYED,
            ], true))->count(),
            'under_maintenance_or_damaged' => $assets->filter(fn ($a) => in_array($a->status, [
                ResourceAsset::STATUS_UNDER_MAINTENANCE,
                ResourceAsset::STATUS_MAINTENANCE,
                ResourceAsset::STATUS_DAMAGED,
            ], true))->count(),
            'active_allocations' => $allocations->whereIn('status', ['ASSIGNED', 'IN_USE'])->count(),
            'active_human_deployments' => $hrCount,
            'total_asset_value_bdt' => round((float) $assets->sum('acquisition_value_bdt'), 2),
            'by_status' => $assets->groupBy('status')->map->count()->toArray(),
        ];
    }

    public function aggregateWarehouseStats(array $context): array
    {
        $whQuery = $this->scopeFilter->applyAdminUnitScope(Warehouse::query()->where('is_active', true), $context);
        $this->scopeFilter->applyOrganizationFilter($whQuery, $context, 'owning_organization', 'created_by');
        $warehouses = $whQuery->get(['id', 'capacity_mt', 'tier']);

        $whIds = $warehouses->pluck('id')->all();
        $invQuery = WarehouseInventory::query()->with('commodity:id,commodity_code,name_en,name_bn,relief_category_id,minimum_stock_level');
        if (empty($whIds)) {
            $inventories = collect();
        } else {
            $invQuery->whereIn('warehouse_id', $whIds);
            if (!empty($context['relief_category_id'])) {
                $catId = $context['relief_category_id'];
                $invQuery->whereHas('commodity', fn ($q) => $q->where('relief_category_id', $catId));
            }
            $inventories = $invQuery->get();
        }

        $current = (float) $inventories->sum('current_quantity');
        $reserved = (float) $inventories->sum('reserved_quantity');
        $available = max(0.0, $current - $reserved);

        $expiringSoon = $inventories->filter(function ($inv) {
            return $inv->expiry_date && $inv->expiry_date->between(now(), now()->addDays(30)) && (float) $inv->current_quantity > 0;
        })->count();

        $lowStockLots = $inventories->filter(function ($inv) {
            $min = (float) ($inv->commodity?->minimum_stock_level ?? 0);
            return $min > 0 && ((float) $inv->current_quantity - (float) $inv->reserved_quantity) <= $min;
        })->count();

        $commoditiesMissingThreshold = Commodity::where('is_active', true)->where('minimum_stock_level', '<=', 0)->count();

        return [
            'active_warehouses' => $warehouses->count(),
            'total_capacity_mt' => round((float) $warehouses->sum('capacity_mt'), 2),
            'total_stock_batches' => $inventories->count(),
            'current_stock_qty' => round($current, 2),
            'reserved_stock_qty' => round($reserved, 2),
            'available_stock_qty' => round($available, 2),
            'expiring_within_30d_batches' => $expiringSoon,
            'low_stock_batches' => $lowStockLots,
            'commodities_missing_threshold' => $commoditiesMissingThreshold,
            'by_warehouse_tier' => $warehouses->groupBy('tier')->map->count()->toArray(),
        ];
    }

    public function aggregateVolunteerStats(array $context): array
    {
        $volunteers = $this->scopedVolunteersQuery($context)->get([
            'id',
            'overall_verification_status',
            'availability_status',
            'gender',
        ]);

        $depQuery = $this->scopeFilter->applyAdminUnitScope(VolunteerDeployment::query(), $context);
        $this->scopeFilter->applyDisasterFilters($depQuery, $context);
        $this->scopeFilter->applyDateRange($depQuery, $context, 'start_date', true);
        $deployments = $depQuery->get(['id', 'deployment_status']);

        $attQuery = VolunteerAttendance::query();
        if (!$context['is_national'] || !empty($context['requested_unit'])) {
            $volIds = $volunteers->pluck('id')->all();
            $attQuery->whereIn('volunteer_id', $volIds ?: ['00000000-0000-0000-0000-000000000000']);
        }
        $confirmedMinutes = (int) $attQuery->where('confirmation_status', 'CONFIRMED')->sum('duration_minutes');

        return [
            'total_volunteers' => $volunteers->count(),
            'verified_volunteers' => $volunteers->where('overall_verification_status', Volunteer::VERIFICATION_STATUS_VERIFIED)->count(),
            'pending_verification' => $volunteers->whereIn('overall_verification_status', [
                Volunteer::VERIFICATION_STATUS_DRAFT,
                Volunteer::VERIFICATION_STATUS_PENDING,
            ])->count(),
            'available_volunteers' => $volunteers->where('availability_status', Volunteer::AVAILABILITY_AVAILABLE)->count(),
            'deployed_volunteers' => $volunteers->where('availability_status', Volunteer::AVAILABILITY_DEPLOYED)->count(),
            'active_deployments' => $deployments->whereIn('deployment_status', VolunteerDeployment::ACTIVE_STATUSES)->count(),
            'completed_deployments' => $deployments->where('deployment_status', VolunteerDeployment::STATUS_COMPLETED)->count(),
            'confirmed_duty_hours' => round($confirmedMinutes / 60, 2),
            'by_gender' => $volunteers->groupBy(fn ($v) => $v->gender ?: 'UNSPECIFIED')->map->count()->toArray(),
        ];
    }

    public function aggregateProjectStats(array $context): array
    {
        $projects = $this->scopedProjectsQuery($context)->get([
            'id',
            'status',
            'approved_budget_bdt',
            'released_funds_bdt',
            'expenditure_bdt',
            'physical_progress_pct',
            'financial_progress_pct',
            'is_delayed',
        ]);

        $count = $projects->count();

        return [
            'total_projects' => $count,
            'ongoing' => $projects->whereIn('status', Project::ACTIVE_STATUSES)->count(),
            'completed_or_closed' => $projects->whereIn('status', [Project::STATUS_COMPLETED, Project::STATUS_CLOSED])->count(),
            'delayed_count' => $projects->where('is_delayed', true)->count(),
            'total_approved_budget_bdt' => round((float) $projects->sum('approved_budget_bdt'), 2),
            'total_released_funds_bdt' => round((float) $projects->sum('released_funds_bdt'), 2),
            'total_expenditure_bdt' => round((float) $projects->sum('expenditure_bdt'), 2),
            'avg_physical_progress_pct' => $count > 0 ? round((float) $projects->avg('physical_progress_pct'), 2) : 0.0,
            'avg_financial_progress_pct' => $count > 0 ? round((float) $projects->avg('financial_progress_pct'), 2) : 0.0,
            'by_status' => $projects->groupBy('status')->map->count()->toArray(),
        ];
    }

    public function aggregateResponseStats(array $context): array
    {
        $ops = $this->scopedResponseOperationsQuery($context)
            ->withCount(['teams', 'tasks'])
            ->get(['id', 'status', 'priority']);

        $opIds = $ops->pluck('id')->all();
        $tasks = empty($opIds)
            ? collect()
            : ResponseTask::whereIn('response_operation_id', $opIds)->get(['id', 'status', 'progress_percentage']);

        $sitrepCount = empty($opIds)
            ? 0
            : ResponseSituationReport::whereIn('response_operation_id', $opIds)->count();

        return [
            'total_operations' => $ops->count(),
            'active_or_ongoing' => $ops->whereIn('status', [
                ResponseOperation::STATUS_ACTIVATED,
                ResponseOperation::STATUS_ONGOING,
            ])->count(),
            'completed_or_closed' => $ops->whereIn('status', [
                ResponseOperation::STATUS_COMPLETED,
                ResponseOperation::STATUS_CLOSED,
            ])->count(),
            'total_teams' => (int) $ops->sum('teams_count'),
            'total_tasks' => $tasks->count(),
            'completed_tasks' => $tasks->where('status', 'COMPLETED')->count(),
            'avg_task_progress_pct' => $tasks->count() > 0 ? round((float) $tasks->avg('progress_percentage'), 2) : 0.0,
            'field_sitreps_count' => $sitrepCount,
            'by_status' => $ops->groupBy('status')->map->count()->toArray(),
        ];
    }

    /**
     * Detect missing or incomplete data across modules so reports never mislead decision-makers.
     */
    public function detectCompletenessNotices(
        array $disasterStats,
        array $beneficiaryStats,
        array $reliefStats,
        array $damageStats,
        array $warehouseStats,
        array $projectStats
    ): array {
        $notices = [];

        if (($damageStats['unverified_estimates_count'] ?? 0) > 0) {
            $notices[] = [
                'code' => 'UNVERIFIED_DAMAGE_ESTIMATES_EXCLUDED',
                'severity' => 'INFO',
                'count' => $damageStats['unverified_estimates_count'],
                'message_en' => "{$damageStats['unverified_estimates_count']} D-Form assessment(s) are unverified/draft and are strictly separated from verified loss totals.",
                'message_bn' => "{$damageStats['unverified_estimates_count']}টি ডি-ফর্ম নিরূপণ এখনো যাচাইকৃত নয় এবং সেগুলো যাচাইকৃত আর্থিক ক্ষতি থেকে পৃথক রাখা হয়েছে।",
            ];
        }

        if (($disasterStats['missing_impact_summary_count'] ?? 0) > 0) {
            $notices[] = [
                'code' => 'MISSING_DISASTER_IMPACT_SUMMARY',
                'severity' => 'WARNING',
                'count' => $disasterStats['missing_impact_summary_count'],
                'message_en' => "{$disasterStats['missing_impact_summary_count']} disaster event(s) have not recorded an impact summary yet.",
                'message_bn' => "{$disasterStats['missing_impact_summary_count']}টি দুর্যোগের প্রভাব সারসংক্ষেপ এখনো যুক্ত হয়নি।",
            ];
        }

        if (($beneficiaryStats['unverified_nid_count'] ?? 0) > 0) {
            $notices[] = [
                'code' => 'BENEFICIARY_NID_UNVERIFIED',
                'severity' => 'WARNING',
                'count' => $beneficiaryStats['unverified_nid_count'],
                'message_en' => "{$beneficiaryStats['unverified_nid_count']} registered household(s) have not completed NID verification.",
                'message_bn' => "{$beneficiaryStats['unverified_nid_count']}টি নিবন্ধিত পরিবারের এনআইডি যাচাই এখনো সম্পন্ন হয়নি।",
            ];
        }

        if (($reliefStats['vouchers_unverified_count'] ?? 0) > 0) {
            $notices[] = [
                'code' => 'RELIEF_VOUCHERS_AWAITING_TAG_OFFICER',
                'severity' => 'INFO',
                'count' => $reliefStats['vouchers_unverified_count'],
                'message_en' => "{$reliefStats['vouchers_unverified_count']} distribution voucher(s) are awaiting independent Tag Officer verification.",
                'message_bn' => "{$reliefStats['vouchers_unverified_count']}টি ত্রাণ বিতরণ ভাউচার ট্যাগ কর্মকর্তার যাচাইয়ের অপেক্ষায় রয়েছে।",
            ];
        }

        if (($warehouseStats['commodities_missing_threshold'] ?? 0) > 0) {
            $notices[] = [
                'code' => 'WAREHOUSE_MISSING_MIN_THRESHOLD',
                'severity' => 'INFO',
                'count' => $warehouseStats['commodities_missing_threshold'],
                'message_en' => "{$warehouseStats['commodities_missing_threshold']} commodity catalog item(s) have no minimum buffer threshold configured.",
                'message_bn' => "{$warehouseStats['commodities_missing_threshold']}টি পণ্যের ন্যূনতম বাফার মজুদ সীমা নির্ধারিত নেই।",
            ];
        }

        if (($projectStats['delayed_count'] ?? 0) > 0) {
            $notices[] = [
                'code' => 'DELAYED_PROJECTS_FLAGGED',
                'severity' => 'WARNING',
                'count' => $projectStats['delayed_count'],
                'message_en' => "{$projectStats['delayed_count']} project(s) are currently flagged as delayed.",
                'message_bn' => "{$projectStats['delayed_count']}টি প্রকল্প নির্ধারিত সময়ের চেয়ে বিলম্বিত হিসেবে চিহ্নিত হয়েছে।",
            ];
        }

        return $notices;
    }

    // ------------------------------------------------------------------
    // Scoped Query Builders (Shared across Dashboard, Geo, Time & Builder)
    // ------------------------------------------------------------------

    public function scopedDisastersQuery(array $context)
    {
        $query = DisasterEvent::query();
        $this->scopeFilter->applyDisasterScope($query, $context);
        $this->scopeFilter->applyOrganizationFilter($query, $context, null, 'created_by');
        $this->scopeFilter->applyDateRange($query, $context, 'declaration_date', true);

        return $query;
    }

    public function scopedHouseholdsQuery(array $context)
    {
        $query = Household::query();
        $this->scopeFilter->applyAdminUnitScope($query, $context);
        $this->scopeFilter->applyOrganizationFilter($query, $context, null, 'created_by');
        $this->scopeFilter->applyDateRange($query, $context, 'created_at', true);

        if ($context['is_external_partner']) {
            $query->where('verification_status', 'APPROVED');
        } elseif (!empty($context['beneficiary_status'])) {
            $query->where('verification_status', $context['beneficiary_status']);
        }

        if (!empty($context['disaster_event_id'])) {
            $eventId = $context['disaster_event_id'];
            $query->whereHas('disasterEligibilities', fn ($q) => $q->where('disaster_event_id', $eventId));
        }

        if (!empty($context['beneficiary_category'])) {
            $cat = strtoupper((string) $context['beneficiary_category']);
            match ($cat) {
                'EXTREME_POOR', 'POOR', 'MODERATE', 'NON_POOR' => $query->where('income_category', $cat),
                'FEMALE_HEADED' => $query->where('is_female_headed', true),
                'ELDERLY' => $query->where('has_elderly', true),
                'DISABLED' => $query->where('has_disabled', true),
                'CHILDREN_INFANTS' => $query->where('has_children_infants', true),
                'PREGNANT_LACTATING' => $query->where('has_pregnant_lactating', true),
                'DISPLACED' => $query->where('is_displaced', true),
                'HIGH_VULNERABILITY' => $query->where('vulnerability_score', '>=', 60),
                default => null,
            };
        }

        return $query;
    }

    public function scopedRequisitionsQuery(array $context)
    {
        $query = ReliefRequisition::query();
        $this->scopeFilter->applyAdminUnitScope($query, $context);
        $this->scopeFilter->applyDisasterFilters($query, $context);
        $this->scopeFilter->applyOrganizationFilter($query, $context, 'requesting_organization', 'created_by');
        $this->scopeFilter->applyDateRange($query, $context, 'request_date', true);

        if (!empty($context['relief_category_id'])) {
            $catId = $context['relief_category_id'];
            $query->whereHas('items.commodity', fn ($q) => $q->where('relief_category_id', $catId));
        }

        if (!empty($context['relief_status'])) {
            $query->where('status', $context['relief_status']);
        }

        return $query;
    }

    public function scopedAllocationsQuery(array $context)
    {
        $query = ReliefAllocation::query();
        $this->scopeFilter->applyAdminUnitScope($query, $context);
        $this->scopeFilter->applyDisasterFilters($query, $context);
        $this->scopeFilter->applyOrganizationFilter($query, $context, null, 'created_by');
        $this->scopeFilter->applyDateRange($query, $context, 'created_at', true);

        if (!empty($context['relief_category_id'])) {
            $catId = $context['relief_category_id'];
            $query->whereHas('items.commodity', fn ($q) => $q->where('relief_category_id', $catId));
        }

        if (!empty($context['relief_status'])) {
            $query->where('status', $context['relief_status']);
        }

        return $query;
    }

    public function scopedVouchersQuery(array $context)
    {
        $query = DistributionVoucher::query();
        $isPgsql = DB::getDriverName() === 'pgsql';
        $allocItemsTable = $isPgsql ? 'logistics.relief_allocation_items' : 'relief_allocation_items';
        $allocsTable = $isPgsql ? 'logistics.relief_allocations' : 'relief_allocations';
        $commoditiesTable = $isPgsql ? 'logistics.commodities' : 'commodities';
        $householdsTable = $isPgsql ? 'beneficiary.households' : 'households';
        $adminTable = (new AdministrativeUnit())->getTable();
        $vouchersTable = $query->getModel()->getTable();

        $pathsToFilter = [];
        if (!empty($context['requested_unit'])) {
            $pathsToFilter[] = rtrim((string) $context['requested_unit']->ancestry_path, '/') . '/';
        } elseif (!$context['is_national']) {
            $pathsToFilter = $context['accessible_paths'];
        }

        if (!empty($pathsToFilter) && !in_array('/', $pathsToFilter, true)) {
            $query->whereExists(function ($sub) use ($householdsTable, $adminTable, $vouchersTable, $pathsToFilter) {
                $sub->selectRaw('1')
                    ->from($householdsTable)
                    ->join($adminTable, "{$adminTable}.id", '=', "{$householdsTable}.administrative_unit_id")
                    ->whereColumn("{$householdsTable}.id", "{$vouchersTable}.household_id")
                    ->where(function ($pq) use ($pathsToFilter, $adminTable) {
                        foreach ($pathsToFilter as $p) {
                            $norm = rtrim((string) $p, '/') . '/';
                            $pq->orWhere("{$adminTable}.ancestry_path", 'like', $norm . '%');
                        }
                    });
            });
        }

        if (!empty($context['disaster_event_id']) || !empty($context['relief_category_id'])) {
            $query->whereExists(function ($sub) use ($allocItemsTable, $allocsTable, $commoditiesTable, $vouchersTable, $context) {
                $sub->selectRaw('1')
                    ->from($allocItemsTable)
                    ->join($allocsTable, "{$allocsTable}.id", '=', "{$allocItemsTable}.relief_allocation_id")
                    ->join($commoditiesTable, "{$commoditiesTable}.id", '=', "{$allocItemsTable}.commodity_id")
                    ->whereColumn("{$allocItemsTable}.id", "{$vouchersTable}.relief_allocation_item_id")
                    ->when($context['disaster_event_id'], fn ($q, $id) => $q->where("{$allocsTable}.disaster_event_id", $id))
                    ->when($context['relief_category_id'], fn ($q, $id) => $q->where("{$commoditiesTable}.relief_category_id", $id));
            });
        }

        $this->scopeFilter->applyOrganizationFilter($query, $context, null, 'distributed_by');
        $this->scopeFilter->applyDateRange($query, $context, 'distributed_at', true);

        return $query;
    }

    public function scopedDamageQuery(array $context)
    {
        $query = DamageAssessment::query();
        $this->scopeFilter->applyAdminUnitScope($query, $context);
        $this->scopeFilter->applyDisasterFilters($query, $context);
        $this->scopeFilter->applyOrganizationFilter($query, $context, 'assessing_organization', 'created_by');
        $this->scopeFilter->applyDateRange($query, $context, 'assessment_date', true);

        if ($context['is_external_partner']) {
            $query->whereIn('verification_status', DamageAssessment::REPORTABLE_STATUSES);
        } elseif (!empty($context['assessment_status'])) {
            $query->where('verification_status', strtoupper((string) $context['assessment_status']));
        }

        return $query;
    }

    public function scopedProjectsQuery(array $context)
    {
        $query = Project::query();
        $this->scopeFilter->applyAdminUnitScope($query, $context);
        $this->scopeFilter->applyDisasterFilters($query, $context);
        $this->scopeFilter->applyOrganizationFilter($query, $context, 'implementing_organization', 'created_by');
        $this->scopeFilter->applyDateRange($query, $context, 'start_date', true);

        if (!empty($context['project_id'])) {
            $query->where('id', $context['project_id']);
        }

        if (!empty($context['project_status'])) {
            $query->where('status', $context['project_status']);
        }

        return $query;
    }

    public function scopedResponseOperationsQuery(array $context)
    {
        $query = ResponseOperation::query();
        $this->scopeFilter->applyAdminUnitScope($query, $context);
        $this->scopeFilter->applyDisasterFilters($query, $context);
        $this->scopeFilter->applyOrganizationFilter($query, $context, 'lead_organization', 'created_by');
        $this->scopeFilter->applyDateRange($query, $context, 'start_date', true);

        return $query;
    }

    public function scopedVolunteersQuery(array $context)
    {
        $query = Volunteer::query();
        $this->scopeFilter->applyAdminUnitScope($query, $context);
        $this->scopeFilter->applyDateRange($query, $context, 'created_at', true);

        if ($context['is_external_partner']) {
            $query->where('overall_verification_status', Volunteer::VERIFICATION_STATUS_VERIFIED);
        }

        if (!empty($context['organization_id'])) {
            $orgId = $context['organization_id'];
            $query->where(function ($q) use ($orgId) {
                $q->where('organization_id', $orgId);
            });
        }

        return $query;
    }

    protected function buildTimeBuckets(Carbon $start, Carbon $end, string $granularity): array
    {
        $buckets = [];
        $cursor = $start->copy();
        $safety = 0;

        while ($cursor->lte($end) && $safety < 120) {
            $safety++;
            [$bStart, $bEnd, $label, $next] = match ($granularity) {
                'DAILY', 'CUSTOM' => [
                    $cursor->copy()->startOfDay(),
                    $cursor->copy()->endOfDay(),
                    $cursor->format('Y-m-d'),
                    $cursor->copy()->addDay(),
                ],
                'WEEKLY' => [
                    $cursor->copy()->startOfWeek(),
                    $cursor->copy()->endOfWeek(),
                    $cursor->format('Y-\WW'),
                    $cursor->copy()->addWeek(),
                ],
                'QUARTERLY' => [
                    $cursor->copy()->startOfQuarter(),
                    $cursor->copy()->endOfQuarter(),
                    $cursor->year . '-Q' . $cursor->quarter,
                    $cursor->copy()->addQuarter(),
                ],
                'ANNUAL' => [
                    $cursor->copy()->startOfYear(),
                    $cursor->copy()->endOfYear(),
                    (string) $cursor->year,
                    $cursor->copy()->addYear(),
                ],
                default => [
                    $cursor->copy()->startOfMonth(),
                    $cursor->copy()->endOfMonth(),
                    $cursor->format('Y-m'),
                    $cursor->copy()->addMonth(),
                ],
            };

            if ($bStart->lt($start)) {
                $bStart = $start->copy();
            }
            if ($bEnd->gt($end)) {
                $bEnd = $end->copy();
            }

            $buckets[] = [
                'period_label' => $label,
                'from_date' => $bStart->toDateString(),
                'to_date' => $bEnd->toDateString(),
                'start' => $bStart,
                'end' => $bEnd,
            ];

            $cursor = $next;
        }

        return $buckets;
    }

    protected function summarizeWindow(
        Collection $disasters,
        Collection $households,
        Collection $vouchers,
        Collection $assessments,
        Collection $projects,
        Collection $operations,
        Carbon $start,
        Carbon $end
    ): array {
        $winAssessments = $assessments->filter(fn ($r) => $this->inRange($r->assessment_date, $start, $end));
        $winVerified = $winAssessments->filter(fn ($r) => in_array($r->verification_status, DamageAssessment::REPORTABLE_STATUSES, true));
        $winVouchers = $vouchers->filter(fn ($r) => $this->inRange($r->distributed_at, $start, $end));

        return [
            'disasters_count' => $disasters->filter(fn ($r) => $this->inRange($r->declaration_date, $start, $end))->count(),
            'households_registered' => $households->filter(fn ($r) => $this->inRange($r->created_at, $start, $end))->count(),
            'vouchers_issued' => $winVouchers->count(),
            'relief_qty_distributed' => round((float) $winVouchers->sum('quantity_disbursed'), 2),
            'verified_damage_assessments' => $winVerified->count(),
            'verified_damage_loss_bdt' => round((float) $winVerified->sum('total_estimated_loss_bdt'), 2),
            'projects_started' => $projects->filter(fn ($r) => $this->inRange($r->start_date, $start, $end))->count(),
            'response_operations_started' => $operations->filter(fn ($r) => $this->inRange($r->start_date, $start, $end))->count(),
        ];
    }

    protected function inRange($value, Carbon $start, Carbon $end): bool
    {
        if (!$value) {
            return false;
        }
        $dt = $value instanceof Carbon ? $value : Carbon::parse($value);
        return $dt->between($start, $end);
    }

    protected function buildCacheKey(string $prefix, User $actor, array $context): string
    {
        $keyPayload = [
            'actor_national' => $context['is_national'],
            'actor_partner' => $context['is_external_partner'],
            'paths' => $context['accessible_paths'],
            'filters' => [
                $context['administrative_unit_id'],
                $context['division_id'] ?? null,
                $context['district_id'] ?? null,
                $context['upazila_id'] ?? null,
                $context['union_id'] ?? null,
                $context['organization_id'],
                $context['organization_name'],
                $context['disaster_event_id'],
                $context['disaster_category'],
                $context['beneficiary_category'],
                $context['beneficiary_status'] ?? null,
                $context['project_id'],
                $context['project_status'] ?? null,
                $context['relief_category_id'],
                $context['relief_status'] ?? null,
                $context['assessment_status'],
                $context['date_from'],
                $context['date_to'],
                $context['include_unverified'],
            ],
        ];

        return 'reporting:' . $prefix . ':' . sha1(json_encode($keyPayload));
    }

    /**
     * Real-time operational monitoring indicators backed directly by scoped DB queries.
     */
    public function getRealtimeIndicators(User $actor, array $rawFilters = []): array
    {
        $context = $this->scopeFilter->resolveContext($actor, $rawFilters);

        $alertsQuery = Alert::query()->whereIn('status', [
            Alert::STATUS_ACTIVE,
            Alert::STATUS_ESCALATED,
            Alert::STATUS_ACKNOWLEDGED,
        ]);
        $this->scopeFilter->applyAdminUnitScope($alertsQuery, $context);
        $activeAlerts = $alertsQuery->orderByDesc('triggered_at')->limit(5)->get([
            'id',
            'alert_no',
            'category',
            'severity',
            'status',
            'title_en',
            'title_bn',
            'source_module',
            'triggered_at',
        ]);
        $activeAlertsCount = (clone $alertsQuery)->count();

        $wfQuery = WorkflowInstance::query()->whereNotIn('current_state', WorkflowInstance::TERMINAL_STATES);
        $this->scopeFilter->applyAdminUnitScope($wfQuery, $context);
        $pendingWorkflows = (clone $wfQuery)->count();
        $overdueWorkflows = (clone $wfQuery)->whereNotNull('due_at')->where('due_at', '<', now())->count();

        $vouchers24hQuery = $this->scopedVouchersQuery($context)
            ->where('is_voided', false)
            ->where('distributed_at', '>=', now()->subHours(24));
        $vouchers24hCount = (clone $vouchers24hQuery)->count();
        $vouchers24hQty = round((float) (clone $vouchers24hQuery)->sum('quantity_disbursed'), 2);

        $opsQuery = $this->scopedResponseOperationsQuery($context)
            ->whereIn('status', [ResponseOperation::STATUS_ACTIVATED, ResponseOperation::STATUS_ONGOING]);
        $activeOpIds = $opsQuery->pluck('id')->all();
        $activeTasksCount = empty($activeOpIds)
            ? 0
            : ResponseTask::whereIn('response_operation_id', $activeOpIds)
                ->where('status', '!=', 'COMPLETED')
                ->count();

        $emergencyDisasters = $this->scopedDisastersQuery($context)
            ->where('is_emergency_declared', true)
            ->whereIn('lifecycle_phase', [
                DisasterEvent::PHASE_REPORTED,
                DisasterEvent::PHASE_UNDER_ASSESSMENT,
                DisasterEvent::PHASE_VERIFIED,
                DisasterEvent::PHASE_ACTIVE,
                DisasterEvent::PHASE_RESPONSE_ONGOING,
            ])->count();

        $whStats = $this->aggregateWarehouseStats($context);

        $dbHealthy = true;
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $dbHealthy = false;
        }

        return [
            'checked_at' => now()->toIso8601String(),
            'refresh_interval_seconds' => 30,
            'database_status' => $dbHealthy ? 'CONNECTED' : 'DEGRADED',
            'indicators' => [
                'emergency_disasters_active' => $emergencyDisasters,
                'active_system_alerts' => $activeAlertsCount,
                'pending_workflows' => $pendingWorkflows,
                'overdue_workflows' => $overdueWorkflows,
                'vouchers_last_24h' => $vouchers24hCount,
                'relief_qty_last_24h' => $vouchers24hQty,
                'active_response_tasks' => $activeTasksCount,
                'warehouse_low_stock_batches' => $whStats['low_stock_batches'],
                'warehouse_expiring_30d_batches' => $whStats['expiring_within_30d_batches'],
            ],
            'recent_alerts' => $activeAlerts->map(fn ($a) => [
                'id' => $a->id,
                'alert_no' => $a->alert_no,
                'category' => $a->category,
                'severity' => $a->severity,
                'status' => $a->status,
                'title_en' => $a->title_en,
                'title_bn' => $a->title_bn,
                'source_module' => $a->source_module,
                'triggered_at' => $a->triggered_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * Resolve role-based dashboard persona and child geographical breakdown tier.
     */
    public function resolveRoleDashboardProfile(User $actor): array
    {
        $roles = $actor->getEffectiveRoleCodes();
        $scope = $actor->getAdministrativeScope();
        $tier = strtoupper((string) ($scope['tier_level'] ?? 'NATIONAL'));

        $isExternal = in_array('ROLE_EXTERNAL_PARTNER', $roles, true) && !$actor->isNationalScope();
        $ministryRoles = [
            'ROLE_SUPER_ADMIN',
            'ROLE_MINISTRY_EXECUTIVE',
            'ROLE_NEOC_DIRECTOR',
            'ROLE_NATIONAL_AUDITOR',
            'ROLE_DDM_DIRECTOR_GENERAL',
            'ROLE_DDM_RELIEF_DIRECTOR',
            'ROLE_DDM_PLANNING_DIRECTOR',
            'ROLE_DDM_PLANNING_OFFICER',
        ];
        $divisionalRoles = ['ROLE_DIVISIONAL_COMMISSIONER'];
        $districtRoles = ['ROLE_DEPUTY_COMMISSIONER', 'ROLE_DRRO'];
        $upazilaRoles = ['ROLE_UNO', 'ROLE_PIO'];

        if ($isExternal) {
            return [
                'persona' => 'EXTERNAL_PARTNER',
                'title_en' => 'Humanitarian Partner Aggregated Dashboard',
                'title_bn' => 'মানবিক অংশীদার সমন্বিত ড্যাশবোর্ড',
                'subtitle_en' => 'Anonymized, non-PII national & regional disaster overview for partner coordination',
                'subtitle_bn' => 'অংশীদার সমন্বয়ের জন্য বেনামী ও ব্যক্তি-তথ্যবিহীন সমন্বিত দুর্যোগ চিত্র',
                'breakdown_tier' => 'DIVISION',
                'user_tier' => $tier,
                'roles' => $roles,
            ];
        }

        if ($actor->isNationalScope() || count(array_intersect($roles, $ministryRoles)) > 0) {
            return [
                'persona' => 'MINISTRY_ADMIN',
                'title_en' => 'Ministry / National Command Dashboard',
                'title_bn' => 'মন্ত্রণালয় ও জাতীয় কমান্ড ড্যাশবোর্ড',
                'subtitle_en' => 'National disaster situational overview across divisions, reserves, relief, and projects',
                'subtitle_bn' => 'সকল বিভাগ, জাতীয় মজুদ, ত্রাণ কার্যক্রম ও প্রকল্পের সমন্বিত জাতীয় চিত্র',
                'breakdown_tier' => 'DIVISION',
                'user_tier' => $tier,
                'roles' => $roles,
            ];
        }

        if ($tier === 'DIVISION' || count(array_intersect($roles, $divisionalRoles)) > 0) {
            return [
                'persona' => 'DIVISIONAL_OFFICER',
                'title_en' => 'Divisional Operations Dashboard',
                'title_bn' => 'বিভাগীয় দুর্যোগ ব্যবস্থাপনা ড্যাশবোর্ড',
                'subtitle_en' => 'Division-level disaster overview with constituent district comparisons',
                'subtitle_bn' => 'বিভাগীয় পর্যায়ের দুর্যোগ পরিস্থিতি ও আওতাধীন জেলাগুলোর তুলনামূলক বিশ্লেষণ',
                'breakdown_tier' => 'DISTRICT',
                'user_tier' => $tier,
                'roles' => $roles,
            ];
        }

        if ($tier === 'DISTRICT' || count(array_intersect($roles, $districtRoles)) > 0) {
            return [
                'persona' => 'DISTRICT_OFFICER',
                'title_en' => 'District Disaster Control Dashboard',
                'title_bn' => 'জেলা দুর্যোগ নিয়ন্ত্রণ ড্যাশবোর্ড',
                'subtitle_en' => 'District-level operational overview with upazila breakdowns, D-Forms, and godowns',
                'subtitle_bn' => 'জেলা পর্যায়ের কার্যক্রম, উপজেলা ভিত্তিক বণ্টন, ডি-ফর্ম ও এলএসডি মজুদ পরিস্থিতি',
                'breakdown_tier' => 'UPAZILA',
                'user_tier' => $tier,
                'roles' => $roles,
            ];
        }

        if ($tier === 'UPAZILA' || count(array_intersect($roles, $upazilaRoles)) > 0) {
            return [
                'persona' => 'UPAZILA_OFFICER',
                'title_en' => 'Upazila Operations Dashboard',
                'title_bn' => 'উপজেলা দুর্যোগ কার্যক্রম ড্যাশবোর্ড',
                'subtitle_en' => 'Upazila-level overview across unions, household vetting, relief, and rehabilitation',
                'subtitle_bn' => 'ইউনিয়ন ভিত্তিক উপকারভোগী যাচাই, ত্রাণ বিতরণ ও পুনর্বাসন প্রকল্পের উপজেলা চিত্র',
                'breakdown_tier' => 'UNION',
                'user_tier' => $tier,
                'roles' => $roles,
            ];
        }

        return [
            'persona' => 'FIELD_OFFICER',
            'title_en' => 'Field Operations & Assigned Unit Dashboard',
            'title_bn' => 'মাঠ পর্যায়ের দায়িত্বপ্রাপ্ত এলাকা ড্যাশবোর্ড',
            'subtitle_en' => 'Assigned field-level operational tasks, surveys, vouchers, and local readiness',
            'subtitle_bn' => 'দায়িত্বপ্রাপ্ত মাঠ এলাকার জরিপ, ভাউচার যাচাই, সাড়াদান ও স্থানীয় প্রস্তুতি',
            'breakdown_tier' => 'UNION',
            'user_tier' => $tier,
            'roles' => $roles,
        ];
    }

    /**
     * Unified Central IDMS Dashboard payload combining 12 operational dimensions,
     * role-based subordinate breakdown, GIS map summary, and real-time telemetry.
     */
    public function getCentralDashboard(User $actor, array $rawFilters = []): array
    {
        $context = $this->scopeFilter->resolveContext($actor, $rawFilters);
        $roleProfile = $this->resolveRoleDashboardProfile($actor);

        $executive = $this->getExecutiveDashboard($actor, $rawFilters);
        $geoFilters = array_merge($rawFilters, ['tier_level' => $roleProfile['breakdown_tier']]);
        $geo = $this->getGeographicalAnalytics($actor, $geoFilters);
        $realtime = $this->getRealtimeIndicators($actor, $rawFilters);
        $gisSummary = $this->buildGisSummary($context, $executive['modules']['disaster'], $geo['heatmap_points'] ?? []);
        $roleFocusPanels = $this->buildRoleFocusPanels($roleProfile['persona'], $executive['modules'], $realtime);

        return [
            'role_profile' => $roleProfile,
            'kpis' => $executive['kpis'],
            'modules' => $executive['modules'],
            'subordinate_breakdown' => [
                'tier_level' => $geo['tier_level'],
                'rows' => $geo['rows'],
                'totals' => $geo['totals'],
            ],
            'gis_summary' => $gisSummary,
            'realtime_indicators' => $realtime,
            'role_focus_panels' => $roleFocusPanels,
            'completeness_notices' => $executive['completeness_notices'],
            'metadata' => $executive['metadata'],
        ];
    }

    protected function buildGisSummary(array $context, array $disasterStats, array $heatmapPoints): array
    {
        $whQuery = $this->scopeFilter->applyAdminUnitScope(Warehouse::query()->where('is_active', true), $context)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');
        $warehouses = $whQuery->limit(50)->get([
            'id',
            'warehouse_code',
            'warehouse_name',
            'warehouse_name_bn',
            'tier',
            'capacity_mt',
            'latitude',
            'longitude',
        ]);

        $locQuery = DisasterLocation::query()
            ->with(['disasterEvent:id,disaster_code,name_en,name_bn,severity_level,lifecycle_phase', 'administrativeUnit:id,name_en,name_bn,latitude,longitude'])
            ->when($context['disaster_event_id'], fn ($q, $id) => $q->where('disaster_event_id', $id));

        if (!empty($context['requested_unit']) || !$context['is_national']) {
            $this->scopeFilter->applyAdminUnitScope($locQuery, $context);
        }

        $disasterMarkers = $locQuery->limit(50)->get()->map(function ($loc) {
            $lat = $loc->latitude ?? $loc->administrativeUnit?->latitude;
            $lng = $loc->longitude ?? $loc->administrativeUnit?->longitude;
            if ($lat === null || $lng === null) {
                return null;
            }
            return [
                'id' => $loc->disasterEvent?->id ?? $loc->id,
                'disaster_code' => $loc->disasterEvent?->disaster_code,
                'name_en' => $loc->disasterEvent?->name_en ?? $loc->administrativeUnit?->name_en,
                'name_bn' => $loc->disasterEvent?->name_bn ?? $loc->administrativeUnit?->name_bn,
                'unit_name_en' => $loc->administrativeUnit?->name_en,
                'unit_name_bn' => $loc->administrativeUnit?->name_bn,
                'severity_level' => $loc->severity_override ?? $loc->disasterEvent?->severity_level,
                'lifecycle_phase' => $loc->disasterEvent?->lifecycle_phase,
                'latitude' => (float) $lat,
                'longitude' => (float) $lng,
            ];
        })->filter()->values()->all();

        // Fallback to active disaster epicenters if disaster_locations lacks explicit coordinates
        if (empty($disasterMarkers)) {
            foreach ($disasterStats['active_events_preview'] ?? [] as $ev) {
                if ($ev['epicenter_lat'] !== null && $ev['epicenter_lng'] !== null) {
                    $disasterMarkers[] = [
                        'id' => $ev['id'],
                        'disaster_code' => $ev['disaster_code'],
                        'name_en' => $ev['name_en'],
                        'name_bn' => $ev['name_bn'],
                        'severity_level' => $ev['severity_level'],
                        'lifecycle_phase' => $ev['lifecycle_phase'],
                        'latitude' => (float) $ev['epicenter_lat'],
                        'longitude' => (float) $ev['epicenter_lng'],
                    ];
                }
            }
        }

        return [
            'heatmap_points' => $heatmapPoints,
            'disaster_markers' => $disasterMarkers,
            'warehouse_markers' => $warehouses->map(fn ($w) => [
                'id' => $w->id,
                'warehouse_code' => $w->warehouse_code,
                'name_en' => $w->warehouse_name,
                'name_bn' => $w->warehouse_name_bn ?: $w->warehouse_name,
                'tier' => $w->tier,
                'capacity_mt' => (float) $w->capacity_mt,
                'latitude' => (float) $w->latitude,
                'longitude' => (float) $w->longitude,
            ])->all(),
        ];
    }

    protected function buildRoleFocusPanels(string $persona, array $modules, array $realtime): array
    {
        $ind = $realtime['indicators'] ?? [];

        return match ($persona) {
            'MINISTRY_ADMIN' => [
                ['key' => 'emergency_disasters', 'label_en' => 'Emergency Disasters Declared', 'label_bn' => 'জরুরি দুর্যোগ ঘোষণা', 'value' => $modules['disaster']['emergency_declared'] ?? 0, 'tone' => 'danger'],
                ['key' => 'national_budget', 'label_en' => 'Approved Project Budget (BDT)', 'label_bn' => 'অনুমোদিত প্রকল্প বাজেট', 'value' => $modules['project']['total_approved_budget_bdt'] ?? 0, 'format' => 'bdt', 'tone' => 'primary'],
                ['key' => 'nid_rate', 'label_en' => 'National NID Verification Rate', 'label_bn' => 'জাতীয় এনআইডি যাচাই হার', 'value' => $modules['nid']['verification_rate_pct'] ?? 0, 'format' => 'pct', 'tone' => 'success'],
                ['key' => 'overdue_workflows', 'label_en' => 'Overdue Workflow Approvals', 'label_bn' => 'বিলম্বিত অনুমোদন কার্যক্রম', 'value' => $ind['overdue_workflows'] ?? 0, 'tone' => 'warning'],
            ],
            'DIVISIONAL_OFFICER' => [
                ['key' => 'active_ops', 'label_en' => 'Division Active Response Ops', 'label_bn' => 'চলমান বিভাগীয় সাড়াদান', 'value' => $modules['response']['active_or_ongoing'] ?? 0, 'tone' => 'danger'],
                ['key' => 'unverified_dforms', 'label_en' => 'D-Forms Pending Verification', 'label_bn' => 'যাচাই অপেক্ষমাণ ডি-ফর্ম', 'value' => $modules['damage']['unverified_estimates_count'] ?? 0, 'tone' => 'warning'],
                ['key' => 'relief_pct', 'label_en' => 'Division Relief Distribution %', 'label_bn' => 'বিভাগীয় ত্রাণ বিতরণ %', 'value' => $modules['relief']['distribution_progress_pct'] ?? 0, 'format' => 'pct', 'tone' => 'success'],
                ['key' => 'delayed_projects', 'label_en' => 'Delayed Recovery Projects', 'label_bn' => 'বিলম্বিত পুনর্বাসন প্রকল্প', 'value' => $modules['project']['delayed_count'] ?? 0, 'tone' => 'info'],
            ],
            'DISTRICT_OFFICER' => [
                ['key' => 'pending_reqs', 'label_en' => 'Pending Relief Requisitions', 'label_bn' => 'অপেক্ষমাণ ত্রাণ চাহিদাপত্র', 'value' => $modules['relief']['pending_requisitions'] ?? 0, 'tone' => 'warning'],
                ['key' => 'unverified_dforms', 'label_en' => 'District D-Forms Awaiting Review', 'label_bn' => 'পর্যালোচনার অপেক্ষায় ডি-ফর্ম', 'value' => $modules['damage']['unverified_estimates_count'] ?? 0, 'tone' => 'danger'],
                ['key' => 'low_stock', 'label_en' => 'LSD Low-Stock Batches', 'label_bn' => 'স্বল্প মজুদ গুদাম ব্যাচ', 'value' => $modules['warehouse']['low_stock_batches'] ?? 0, 'tone' => 'warning'],
                ['key' => 'active_volunteers', 'label_en' => 'Deployed District Volunteers', 'label_bn' => 'মোতায়েনকৃত স্বেচ্ছাসেবক', 'value' => $modules['volunteer']['active_deployments'] ?? 0, 'tone' => 'primary'],
            ],
            'UPAZILA_OFFICER' => [
                ['key' => 'pending_hh', 'label_en' => 'Households Awaiting Vetting', 'label_bn' => 'যাচাই অপেক্ষমাণ পরিবার', 'value' => $modules['beneficiary']['pending_or_draft'] ?? 0, 'tone' => 'warning'],
                ['key' => 'nid_manual', 'label_en' => 'NID Manual Review Queue', 'label_bn' => 'এনআইডি ম্যানুয়াল পর্যালোচনা', 'value' => $modules['nid']['manual_review_required_count'] ?? 0, 'tone' => 'info'],
                ['key' => 'tag_verify', 'label_en' => 'Vouchers Awaiting Tag Officer', 'label_bn' => 'ট্যাগ যাচাই অপেক্ষমাণ ভাউচার', 'value' => $modules['relief']['vouchers_unverified_count'] ?? 0, 'tone' => 'danger'],
                ['key' => 'ongoing_projects', 'label_en' => 'Ongoing Upazila Projects', 'label_bn' => 'চলমান উপজেলা প্রকল্প', 'value' => $modules['project']['ongoing'] ?? 0, 'tone' => 'success'],
            ],
            default => [
                ['key' => 'field_tasks', 'label_en' => 'Active Field Response Tasks', 'label_bn' => 'সক্রিয় মাঠ সাড়াদান কাজ', 'value' => $ind['active_response_tasks'] ?? 0, 'tone' => 'danger'],
                ['key' => 'vouchers_24h', 'label_en' => 'Vouchers Distributed (24h)', 'label_bn' => 'গত ২৪ ঘণ্টায় বিতরণ ভাউচার', 'value' => $ind['vouchers_last_24h'] ?? 0, 'tone' => 'success'],
                ['key' => 'pending_hh', 'label_en' => 'Assigned Draft/Pending Surveys', 'label_bn' => 'অপেক্ষমাণ খানা জরিপ', 'value' => $modules['beneficiary']['pending_or_draft'] ?? 0, 'tone' => 'warning'],
                ['key' => 'nid_pending', 'label_en' => 'NID Requests Pending/Failed', 'label_bn' => 'অপেক্ষমাণ/ব্যর্থ এনআইডি যাচাই', 'value' => ($modules['nid']['pending_count'] ?? 0) + ($modules['nid']['failed_count'] ?? 0), 'tone' => 'info'],
            ],
        };
    }
}
