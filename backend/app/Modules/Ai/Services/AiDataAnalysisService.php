<?php

namespace App\Modules\Ai\Services;

use App\Core\Models\User;
use App\Modules\DamageAssessment\Models\DamageAssessment;
use App\Modules\DamageAssessment\Models\DamageSectorItem;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Reporting\Services\ReportingAggregationService;
use App\Modules\Reporting\Services\ReportingScopeAndFilterService;
use App\Modules\Warehouse\Models\Commodity;
use App\Modules\Warehouse\Models\Warehouse;
use App\Modules\Warehouse\Models\WarehouseInventory;

/**
 * Intelligent Data Analysis Service (Requirement 2):
 * - Disaster trends
 * - Relief requirement changes
 * - Damage patterns (verified vs unverified & by sector)
 * - Resource availability & readiness
 * - Unusual data patterns / anomalies
 * - Missing or inconsistent information
 */
class AiDataAnalysisService
{
    public function __construct(
        protected ReportingAggregationService $aggregationService,
        protected ReportingScopeAndFilterService $scopeFilter,
        protected AiProviderManager $providerManager
    ) {}

    public function analyze(User $actor, array $rawFilters = []): array
    {
        $config = $this->providerManager->assertFeatureEnabled('enable_predictive_analytics');
        $context = $this->scopeFilter->resolveContext($actor, $rawFilters);
        $dashboard = $this->aggregationService->getCentralDashboard($actor, $rawFilters);
        $timeSeries = $this->aggregationService->getTimeBasedAnalytics($actor, $rawFilters);
        $geo = $this->aggregationService->getGeographicalAnalytics($actor, array_merge($rawFilters, ['tier_level' => 'DISTRICT']));

        $modules = $dashboard['modules'] ?? [];
        $kpis = $dashboard['kpis'] ?? [];
        $comparison = $timeSeries['comparison'] ?? [];

        // 1. Disaster Trends
        $disasterDeltaPct = (float) ($comparison['disasters_change_pct'] ?? 0);
        $disasterTrends = [
            'current_period_disasters' => (int) ($comparison['current_disasters'] ?? $kpis['total_disasters'] ?? 0),
            'previous_period_disasters' => (int) ($comparison['previous_disasters'] ?? 0),
            'change_pct' => $disasterDeltaPct,
            'trend_direction' => $disasterDeltaPct > 5 ? 'INCREASING' : ($disasterDeltaPct < -5 ? 'DECREASING' : 'STABLE'),
            'active_disasters' => (int) ($modules['disaster']['active'] ?? 0),
            'emergency_declared' => (int) ($modules['disaster']['emergency_declared'] ?? 0),
            'by_type' => $modules['disaster']['by_type'] ?? [],
        ];

        // 2. Relief Requirement Changes
        $reliefStats = $modules['relief'] ?? [];
        $allocQty = (float) ($reliefStats['total_allocated_qty'] ?? 0);
        $distQty = (float) ($reliefStats['total_distributed_qty'] ?? 0);
        $reliefTrends = [
            'total_requisitions' => (int) ($reliefStats['total_requisitions'] ?? 0),
            'pending_requisitions' => (int) ($reliefStats['pending_requisitions'] ?? 0),
            'total_allocated_qty' => $allocQty,
            'total_distributed_qty' => $distQty,
            'undistributed_gap_qty' => round(max(0, $allocQty - $distQty), 2),
            'distribution_progress_pct' => (float) ($reliefStats['distribution_progress_pct'] ?? 0),
            'relief_change_vs_prev_pct' => (float) ($comparison['relief_distributed_change_pct'] ?? 0),
            'vouchers_voided_count' => (int) ($reliefStats['vouchers_voided_count'] ?? 0),
        ];

        // 3. Damage Patterns (Verified vs Unverified & Sector breakdown)
        $damageAssessmentIds = $this->aggregationService->scopedDamageQuery($context)
            ->whereIn('verification_status', DamageAssessment::REPORTABLE_STATUSES)
            ->pluck('id');

        $sectorPatterns = [];
        if ($damageAssessmentIds->isNotEmpty()) {
            $sectorItems = DamageSectorItem::query()
                ->with('category:id,code,name_en,name_bn')
                ->whereIn('damage_assessment_id', $damageAssessmentIds)
                ->get(['category_id', 'sector_code', 'fully_damaged_count', 'partially_damaged_count', 'estimated_loss_bdt']);

            $grouped = [];
            foreach ($sectorItems as $item) {
                $code = $item->category?->code ?? $item->sector_code ?? 'OTHER';
                if (!isset($grouped[$code])) {
                    $grouped[$code] = [
                        'sector_code' => $code,
                        'name_en' => $item->category?->name_en ?? $code,
                        'name_bn' => $item->category?->name_bn ?? $code,
                        'fully_damaged' => 0,
                        'partially_damaged' => 0,
                        'estimated_loss_bdt' => 0.0,
                    ];
                }
                $grouped[$code]['fully_damaged'] += (int) $item->fully_damaged_count;
                $grouped[$code]['partially_damaged'] += (int) $item->partially_damaged_count;
                $grouped[$code]['estimated_loss_bdt'] += (float) $item->estimated_loss_bdt;
            }
            $sectorPatterns = array_values(collect($grouped)->sortByDesc('estimated_loss_bdt')->take(8)->map(function ($row) {
                $row['estimated_loss_bdt'] = round($row['estimated_loss_bdt'], 2);
                return $row;
            })->all());
        }

        $topDistrictDamage = collect($geo['rows'] ?? [])
            ->sortByDesc('verified_damage_loss_bdt')
            ->take(5)
            ->values()
            ->map(fn ($r) => [
                'administrative_unit_id' => $r['administrative_unit_id'],
                'name_en' => $r['name_en'],
                'name_bn' => $r['name_bn'],
                'verified_damage_loss_bdt' => $r['verified_damage_loss_bdt'],
                'unverified_damage_loss_bdt' => $r['unverified_damage_loss_bdt'],
            ])
            ->all();

        $damagePatterns = [
            'verified_assessments' => (int) ($modules['damage']['verified_assessments'] ?? 0),
            'unverified_assessments' => (int) ($modules['damage']['unverified_estimates_count'] ?? 0),
            'verified_estimated_loss_bdt' => (float) ($modules['damage']['verified_estimated_loss_bdt'] ?? 0),
            'unverified_estimated_loss_bdt' => (float) ($modules['damage']['unverified_estimated_loss_bdt'] ?? 0),
            'by_sector' => $sectorPatterns,
            'top_districts' => $topDistrictDamage,
        ];

        // 4. Resource Availability
        $resStats = $modules['resource'] ?? [];
        $volStats = $modules['volunteer'] ?? [];
        $totalAssets = (int) ($resStats['total_assets'] ?? 0);
        $availableAssets = (int) ($resStats['available'] ?? 0);
        $resourceAvailability = [
            'total_assets' => $totalAssets,
            'available_assets' => $availableAssets,
            'deployed_or_in_use' => (int) ($resStats['assigned_or_in_use'] ?? 0),
            'under_maintenance_or_damaged' => (int) ($resStats['under_maintenance_or_damaged'] ?? 0),
            'readiness_pct' => $totalAssets > 0 ? round(($availableAssets / $totalAssets) * 100, 2) : 0.0,
            'active_volunteer_deployments' => (int) ($volStats['active_deployments'] ?? 0),
            'available_volunteers' => (int) ($volStats['available'] ?? 0),
        ];

        // 5. Unusual Data Patterns / Anomalies
        $anomalies = $this->detectUnusualPatterns($modules, $reliefTrends, $damagePatterns);

        // 6. Missing or Inconsistent Information
        $dataQualityIssues = $this->detectMissingOrInconsistentInfo($context, $dashboard['completeness_notices'] ?? []);

        return [
            'model_name' => $config->active_model_name,
            'model_version' => $config->active_model_version,
            'generated_at' => now()->toIso8601String(),
            'scope' => $dashboard['metadata']['scope'] ?? [],
            'reporting_period' => [
                'from' => $context['date_from'],
                'to' => $context['date_to'],
            ],
            'governance' => [
                'advisory_status' => 'DRAFT_ADVISORY',
                'autonomous_decision_allowed' => false,
                'human_authorization_required' => true,
            ],
            'disaster_trends' => $disasterTrends,
            'relief_requirement_changes' => $reliefTrends,
            'damage_patterns' => $damagePatterns,
            'resource_availability' => $resourceAvailability,
            'unusual_patterns' => $anomalies,
            'data_quality_warnings' => $dataQualityIssues,
            'data_sources' => $dashboard['metadata']['data_sources'] ?? [],
            'limitations_en' => 'Analytical patterns reflect currently committed operational records within the officer\'s authorized scope; unverified D-Forms are tracked separately from official damage loss.',
            'limitations_bn' => 'বিশ্লেষণসমূহ কেবল কর্মকর্তার অনুমোদিত অধিক্ষেত্রে সংরক্ষিত তথ্যের উপর ভিত্তি করে তৈরি; অযাচাইকৃত ডি-ফর্ম পৃথকভাবে গণনা করা হয়েছে।',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function detectUnusualPatterns(array $modules, array $reliefTrends, array $damagePatterns): array
    {
        $anomalies = [];

        $voided = (int) ($reliefTrends['vouchers_voided_count'] ?? 0);
        $issued = (int) ($modules['relief']['vouchers_issued'] ?? 0);
        if ($voided > 0 && ($issued === 0 || ($voided / max(1, $issued + $voided)) >= 0.15)) {
            $anomalies[] = [
                'code' => 'HIGH_VOUCHER_VOID_RATE',
                'severity' => 'WARNING',
                'title_en' => 'Elevated Distribution Voucher Void Rate',
                'title_bn' => 'বিতরণ ভাউচার বাতিলের হার স্বাভাবিকের চেয়ে বেশি',
                'detail_en' => sprintf('%d voided voucher(s) detected against %d valid voucher(s). Inspect reconciliation logs.', $voided, $issued),
                'detail_bn' => sprintf('%dটি বৈধ ভাউচারের বিপরীতে %dটি বাতিল ভাউচার শনাক্ত হয়েছে।', $issued, $voided),
            ];
        }

        if ($damagePatterns['unverified_estimated_loss_bdt'] > max(1, $damagePatterns['verified_estimated_loss_bdt']) * 2 && $damagePatterns['unverified_assessments'] > 0) {
            $anomalies[] = [
                'code' => 'UNVERIFIED_LOSS_EXCEEDS_VERIFIED',
                'severity' => 'WARNING',
                'title_en' => 'Unverified D-Form Estimates Exceed Verified Loss (>2x)',
                'title_bn' => 'অযাচাইকৃত ডি-ফর্মের অনুমান যাচাইকৃত ক্ষতির দ্বিগুণের বেশি',
                'detail_en' => sprintf('Unverified draft estimates (BDT %s) substantially exceed verified loss (BDT %s).', number_format($damagePatterns['unverified_estimated_loss_bdt'], 2), number_format($damagePatterns['verified_estimated_loss_bdt'], 2)),
                'detail_bn' => sprintf('অযাচাইকৃত খসড়া ক্ষতি (৳ %s) যাচাইকৃত ক্ষতির (৳ %s) তুলনায় অনেক বেশি।', number_format($damagePatterns['unverified_estimated_loss_bdt'], 2), number_format($damagePatterns['verified_estimated_loss_bdt'], 2)),
            ];
        }

        $nidFailed = (int) ($modules['nid']['failed_count'] ?? 0);
        $nidTotal = (int) ($modules['nid']['total_requests'] ?? 0);
        if ($nidFailed >= 3 || ($nidTotal > 0 && ($nidFailed / $nidTotal) > 0.25)) {
            $anomalies[] = [
                'code' => 'ELEVATED_NID_FAILURE_RATE',
                'severity' => 'WARNING',
                'title_en' => 'Unusual NID Verification Failure Ratio',
                'title_bn' => 'এনআইডি যাচাইয়ে অস্বাভাবিক ব্যর্থতার হার',
                'detail_en' => sprintf('%d of %d NID verification request(s) failed.', $nidFailed, $nidTotal),
                'detail_bn' => sprintf('মোট %dটি এনআইডি যাচাই অনুরোধের মধ্যে %dটি ব্যর্থ হয়েছে।', $nidTotal, $nidFailed),
            ];
        }

        if ((int) ($modules['disaster']['active'] ?? 0) > 0 && (float) ($modules['warehouse']['available_stock_qty'] ?? 0) <= 0) {
            $anomalies[] = [
                'code' => 'ZERO_AVAILABLE_STOCK_DURING_DISASTER',
                'severity' => 'CRITICAL',
                'title_en' => 'Zero Available Warehouse Stock During Active Disaster',
                'title_bn' => 'সক্রিয় দুর্যোগকালীন সময়ে গুদামে লভ্য মজুদ শূন্য',
                'detail_en' => 'Active disasters exist in scope while available warehouse inventory is zero.',
                'detail_bn' => 'অধিক্ষেত্রে সক্রিয় দুর্যোগ থাকা সত্ত্বেও গুদামে লভ্য মজুদ শূন্য।',
            ];
        }

        return $anomalies;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function detectMissingOrInconsistentInfo(array $context, array $baseNotices): array
    {
        $issues = $baseNotices;

        // Check active disasters missing GPS epicenter or impact summary
        $activeWithoutGeo = $this->aggregationService->scopedDisastersQuery($context)
            ->whereIn('lifecycle_phase', [DisasterEvent::PHASE_ACTIVE, DisasterEvent::PHASE_RESPONSE_ONGOING])
            ->where(function ($q) {
                $q->whereNull('epicenter_lat')->orWhereNull('epicenter_lng');
            })
            ->count();

        if ($activeWithoutGeo > 0) {
            $issues[] = [
                'code' => 'DISASTERS_MISSING_COORDINATES',
                'severity' => 'INFO',
                'count' => $activeWithoutGeo,
                'message_en' => "{$activeWithoutGeo} active disaster event(s) are missing epicenter GIS coordinates.",
                'message_bn' => "{$activeWithoutGeo}টি সক্রিয় দুর্যোগের কেন্দ্রবিন্দু স্থানাঙ্ক (GPS) অনুপস্থিত।",
            ];
        }

        // Check inventories with negative/inconsistent reserved vs current quantity
        $whIds = $this->scopeFilter->applyAdminUnitScope(Warehouse::query()->where('is_active', true), $context)->pluck('id');
        if ($whIds->isNotEmpty()) {
            $inconsistentBatches = WarehouseInventory::query()
                ->whereIn('warehouse_id', $whIds)
                ->whereColumn('reserved_quantity', '>', 'current_quantity')
                ->count();

            if ($inconsistentBatches > 0) {
                $issues[] = [
                    'code' => 'INVENTORY_RESERVED_EXCEEDS_CURRENT',
                    'severity' => 'CRITICAL',
                    'count' => $inconsistentBatches,
                    'message_en' => "{$inconsistentBatches} warehouse batch(es) show reserved quantity exceeding current stock.",
                    'message_bn' => "{$inconsistentBatches}টি গুদাম ব্যাচে সংরক্ষিত পরিমাণ বর্তমান মজুদের চেয়ে বেশি দেখাচ্ছে।",
                ];
            }
        }

        return $issues;
    }
}
