<?php

namespace App\Modules\Ai\Services;

use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\Ai\Models\AiDecisionSnapshot;
use App\Modules\Project\Models\Project;
use App\Modules\Reporting\Services\ReportingAggregationService;
use App\Modules\Reporting\Services\ReportingScopeAndFilterService;
use App\Modules\Warehouse\Models\Warehouse;
use App\Modules\Warehouse\Models\WarehouseInventory;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Predictive Analytics Engine (Requirement 3 & 6):
 * - Disaster risk indicators
 * - Potentially affected population estimates
 * - Relief demand forecasting
 * - Resource requirement forecasting
 * - Inventory shortage forecasting
 * - Project delay risk indicators
 *
 * All outputs are strictly labeled DRAFT_ADVISORY & ESTIMATE (never autonomous actions).
 */
class AiPredictiveAnalyticsService
{
    public function __construct(
        protected ReportingAggregationService $aggregationService,
        protected ReportingScopeAndFilterService $scopeFilter,
        protected AiProviderManager $providerManager
    ) {}

    public function forecast(User $actor, array $rawFilters = [], bool $persistSnapshots = false): array
    {
        $config = $this->providerManager->assertFeatureEnabled('enable_predictive_analytics');
        $context = $this->scopeFilter->resolveContext($actor, $rawFilters);
        $dashboard = $this->aggregationService->getCentralDashboard($actor, $rawFilters);
        $geo = $this->aggregationService->getGeographicalAnalytics($actor, array_merge($rawFilters, ['tier_level' => 'DISTRICT']));

        $modules = $dashboard['modules'] ?? [];
        $kpis = $dashboard['kpis'] ?? [];

        // 1. Disaster Risk Indicators (by scoped district)
        $riskRows = collect($geo['rows'] ?? [])->map(function ($row) {
            $disasters = (int) ($row['disasters_count'] ?? 0);
            $vuln = (int) ($row['vulnerable_households'] ?? 0);
            $loss = (float) ($row['verified_damage_loss_bdt'] ?? 0);
            $coverage = (float) ($row['relief_coverage_pct'] ?? 0);

            $score = min(100, (int) round(
                min(40, $disasters * 18)
                + min(30, $vuln * 1.5)
                + min(20, ($loss > 0 ? log10($loss + 1) * 3 : 0))
                + ($disasters > 0 && $coverage < 50 ? 10 : 0)
            ));

            $level = $score >= 75 ? 'CRITICAL' : ($score >= 50 ? 'HIGH' : ($score >= 25 ? 'MODERATE' : 'LOW'));

            return [
                'administrative_unit_id' => $row['administrative_unit_id'],
                'name_en' => $row['name_en'],
                'name_bn' => $row['name_bn'],
                'risk_score' => $score,
                'risk_level' => $level,
                'basis_actual_disasters' => $disasters,
                'basis_vulnerable_households' => $vuln,
                'is_estimate' => true,
            ];
        })->sortByDesc('risk_score')->take(8)->values()->all();

        $avgRisk = count($riskRows) > 0 ? round(collect($riskRows)->avg('risk_score'), 1) : 0.0;

        // 2. Potentially Affected Population Estimates (Actual vs Estimated)
        $actualAffectedPop = (int) ($modules['disaster']['affected_population'] ?? 0);
        $actualAffectedHh = (int) ($modules['disaster']['affected_households'] ?? 0);
        $highVulnHh = (int) ($modules['beneficiary']['high_vulnerability_count'] ?? 0);
        $activeDisasters = (int) ($modules['disaster']['active'] ?? 0);
        $emergencyCount = (int) ($modules['disaster']['emergency_declared'] ?? 0);

        $expansionFactor = $activeDisasters > 0 ? ($emergencyCount > 0 ? 1.18 : 1.10) : 1.02;
        $estimatedPotentialPop = $actualAffectedPop > 0
            ? (int) round($actualAffectedPop * $expansionFactor + ($highVulnHh * 4.2 * 0.25))
            : (int) round($highVulnHh * 4.2 * ($activeDisasters > 0 ? 0.5 : 0.1));

        $populationEstimate = [
            'actual_reported_affected_population' => $actualAffectedPop,
            'actual_reported_affected_households' => $actualAffectedHh,
            'estimated_potentially_affected_population' => $estimatedPotentialPop,
            'confidence_band_low' => (int) round($estimatedPotentialPop * 0.85),
            'confidence_band_high' => (int) round($estimatedPotentialPop * 1.15),
            'confidence_score' => 0.79,
            'assumptions' => [
                'Average household size assumed at 4.2 members (BBS baseline).',
                'Emergency declarations apply an 18% secondary displacement expansion factor.',
            ],
        ];

        // 3. Relief Demand Forecasting (7-day & 14-day projection)
        $targetHh = max($actualAffectedHh, $highVulnHh);
        $dailyRationPerHh = 2.5; // standard composite emergency unit/household/day
        $forecast7dUnits = round($targetHh * $dailyRationPerHh * 7, 2);
        $forecast14dUnits = round($targetHh * $dailyRationPerHh * 14, 2);
        $currentAvailableStock = (float) ($modules['warehouse']['available_stock_qty'] ?? 0);
        $pendingReqs = (int) ($modules['relief']['pending_requisitions'] ?? 0);

        $reliefDemandForecast = [
            'basis_target_households' => $targetHh,
            'actual_available_warehouse_units' => $currentAvailableStock,
            'actual_pending_requisitions' => $pendingReqs,
            'forecast_7_day_demand_units' => $forecast7dUnits,
            'forecast_14_day_demand_units' => $forecast14dUnits,
            'projected_7_day_deficit_units' => round(max(0, $forecast7dUnits - $currentAvailableStock), 2),
            'confidence_score' => 0.81,
            'assumptions' => [
                'Composite emergency demand modeled at 2.5 units/household/day.',
            ],
        ];

        // 4. Resource Requirement Forecasting
        $availableAssets = (int) ($modules['resource']['available'] ?? 0);
        $totalAssets = (int) ($modules['resource']['total_assets'] ?? 0);
        $activeOps = (int) ($modules['response']['active_or_ongoing'] ?? 0);
        $recommendedAssetsNeeded = max($activeOps * 3, (int) ceil($targetHh / 500));
        $resourceGap = max(0, $recommendedAssetsNeeded - $availableAssets);

        $resourceForecast = [
            'actual_total_assets' => $totalAssets,
            'actual_available_assets' => $availableAssets,
            'active_response_operations' => $activeOps,
            'estimated_required_assets' => $recommendedAssetsNeeded,
            'estimated_asset_shortfall' => $resourceGap,
            'estimated_additional_volunteers_needed' => max(0, (int) ceil($targetHh / 100) - (int) ($modules['volunteer']['available'] ?? 0)),
            'confidence_score' => 0.77,
        ];

        // 5. Inventory Shortage Forecasting (per warehouse & commodity)
        $whQuery = $this->scopeFilter->applyAdminUnitScope(Warehouse::query()->where('is_active', true), $context);
        $warehouses = $whQuery->get(['id', 'warehouse_code', 'warehouse_name', 'warehouse_name_bn', 'administrative_unit_id']);
        $whIds = $warehouses->pluck('id');
        $whMap = $warehouses->keyBy('id');

        $shortageItems = [];
        if ($whIds->isNotEmpty()) {
            $inventories = WarehouseInventory::query()
                ->with('commodity:id,commodity_code,name_en,name_bn,unit_of_measure,minimum_stock_level')
                ->whereIn('warehouse_id', $whIds)
                ->where('status', WarehouseInventory::STATUS_ACTIVE)
                ->get();

            $estimatedDailyBurn = max(1.0, ($targetHh > 0 ? $targetHh * 0.15 : 5.0));

            foreach ($inventories->groupBy(fn ($i) => $i->warehouse_id . '|' . $i->commodity_id) as $group) {
                $first = $group->first();
                $wh = $whMap->get($first->warehouse_id);
                $com = $first->commodity;
                if (!$wh || !$com) {
                    continue;
                }

                $available = (float) $group->sum(fn ($b) => max(0, (float) $b->current_quantity - (float) $b->reserved_quantity));
                $minThreshold = (float) ($com->minimum_stock_level ?? 0);
                $daysOfSupply = round($available / $estimatedDailyBurn, 1);
                $expiring30d = $group->filter(fn ($b) => $b->expiry_date && Carbon::parse($b->expiry_date)->lte(now()->addDays(30)))->count();

                $risk = ($available <= $minThreshold || $daysOfSupply <= 7)
                    ? 'CRITICAL'
                    : ($daysOfSupply <= 14 || $expiring30d > 0 ? 'WARNING' : 'HEALTHY');

                if ($risk !== 'HEALTHY') {
                    $shortageItems[] = [
                        'warehouse_id' => $wh->id,
                        'warehouse_code' => $wh->warehouse_code,
                        'warehouse_name' => $wh->warehouse_name,
                        'warehouse_name_bn' => $wh->warehouse_name_bn,
                        'commodity_id' => $com->id,
                        'commodity_name_en' => $com->name_en,
                        'commodity_name_bn' => $com->name_bn,
                        'unit_of_measure' => $com->unit_of_measure,
                        'actual_available_qty' => round($available, 2),
                        'minimum_stock_level' => round($minThreshold, 2),
                        'estimated_days_of_supply' => $daysOfSupply,
                        'expiring_batches_30d' => $expiring30d,
                        'shortage_risk' => $risk,
                        'is_estimate' => true,
                    ];
                }
            }
        }
        $shortageItems = collect($shortageItems)->sortBy('estimated_days_of_supply')->take(10)->values()->all();

        // 6. Project Delay Risk Indicators
        $projects = $this->aggregationService->scopedProjectsQuery($context)
            ->with('administrativeUnit:id,name_en,name_bn')
            ->whereIn('status', [Project::STATUS_APPROVED, Project::STATUS_ONGOING])
            ->get([
                'id',
                'project_code',
                'title_en',
                'title_bn',
                'administrative_unit_id',
                'physical_progress_pct',
                'start_date',
                'expected_end_date',
                'is_delayed',
                'delay_days',
                'status',
            ]);

        $projectRiskItems = [];
        $highRiskCount = 0;
        foreach ($projects as $project) {
            $elapsedPct = 0.0;
            if ($project->start_date && $project->expected_end_date) {
                $totalDays = max(1, Carbon::parse($project->start_date)->diffInDays(Carbon::parse($project->expected_end_date), false));
                $elapsedDays = max(0, Carbon::parse($project->start_date)->diffInDays(now(), false));
                $elapsedPct = min(100.0, round(($elapsedDays / $totalDays) * 100, 1));
            }
            $lag = round($elapsedPct - (float) $project->physical_progress_pct, 1);
            $isOverdue = $project->expected_end_date && Carbon::parse($project->expected_end_date)->isPast();

            $delayRisk = ($project->is_delayed || $isOverdue || $lag >= 25)
                ? 'HIGH'
                : ($lag >= 10 ? 'MEDIUM' : 'LOW');

            if ($delayRisk === 'HIGH') {
                $highRiskCount++;
            }

            if ($delayRisk !== 'LOW') {
                $projectRiskItems[] = [
                    'project_id' => $project->id,
                    'project_code' => $project->project_code,
                    'title_en' => $project->title_en,
                    'title_bn' => $project->title_bn,
                    'unit_name_en' => $project->administrativeUnit?->name_en,
                    'unit_name_bn' => $project->administrativeUnit?->name_bn,
                    'actual_physical_progress_pct' => (float) $project->physical_progress_pct,
                    'schedule_elapsed_pct' => $elapsedPct,
                    'schedule_lag_pct' => $lag,
                    'is_already_flagged_delayed' => (bool) $project->is_delayed,
                    'delay_risk' => $delayRisk,
                    'is_estimate' => true,
                ];
            }
        }

        $suggestedAssessments = collect($riskRows)
            ->filter(fn ($r) => in_array($r['risk_level'], ['CRITICAL', 'HIGH'], true))
            ->map(fn ($r) => [
                'administrative_unit_id' => $r['administrative_unit_id'],
                'name_en' => $r['name_en'],
                'name_bn' => $r['name_bn'],
                'reason_en' => sprintf('Composite risk score %d/100 (%s) — recommend officer verification of D-Forms and vulnerable households.', $r['risk_score'], $r['risk_level']),
                'reason_bn' => sprintf('ঝুঁকি সূচক %d/১০০ (%s) — কর্মকর্তার মাধ্যমে ডি-ফর্ম ও ঝুঁকিপূর্ণ পরিবার যাচাইয়ের পরামর্শ।', $r['risk_score'], $r['risk_level']),
            ])
            ->values()
            ->all();

        $resourcePlanningConsiderations = [];
        if ($reliefDemandForecast['projected_7_day_deficit_units'] > 0 || count($shortageItems) > 0) {
            $resourcePlanningConsiderations[] = [
                'topic' => 'REPLENISHMENT_PLANNING',
                'title_en' => 'Consider Pre-Positioning Relief Commodities',
                'title_bn' => 'ত্রাণ পণ্য আগাম মজুদের পরিকল্পনা বিবেচনা করুন',
                'detail_en' => sprintf('Projected 7-day demand (%.2f units) vs current stock (%.2f units) indicates %.2f-unit potential shortfall across %d flagged stock item(s). Subject to DRRO/DC authorization.', $forecast7dUnits, $currentAvailableStock, $reliefDemandForecast['projected_7_day_deficit_units'], count($shortageItems)),
                'detail_bn' => sprintf('৭ দিনের সম্ভাব্য চাহিদা (%.2f ইউনিট) ও বর্তমান মজুদের (%.2f ইউনিট) তুলনায় %.2f ইউনিট সম্ভাব্য ঘাটতি রয়েছে। ডিআরআরও/ডিসি অনুমোদন সাপেক্ষে ব্যবস্থা নিন।', $forecast7dUnits, $currentAvailableStock, $reliefDemandForecast['projected_7_day_deficit_units']),
            ];
        }
        if ($resourceGap > 0) {
            $resourcePlanningConsiderations[] = [
                'topic' => 'FLEET_AND_VOLUNTEER_READINESS',
                'title_en' => 'Review Emergency Fleet & Volunteer Mobilization Capacity',
                'title_bn' => 'জরুরি যানবাহন ও স্বেচ্ছাসেবক সক্ষমতা পর্যালোচনা করুন',
                'detail_en' => sprintf('Estimated %d asset(s) needed vs %d available (gap: %d). Verify maintenance schedules before operation assignment.', $recommendedAssetsNeeded, $availableAssets, $resourceGap),
                'detail_bn' => sprintf('সম্ভাব্য প্রয়োজনীয় %dটি সম্পদের বিপরীতে %dটি লভ্য (ঘাটতি: %dটি)।', $recommendedAssetsNeeded, $availableAssets, $resourceGap),
            ];
        }

        $result = [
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
            'disaster_risk_indicators' => [
                'average_risk_score' => $avgRisk,
                'districts' => $riskRows,
            ],
            'affected_population_estimates' => $populationEstimate,
            'relief_demand_forecast' => $reliefDemandForecast,
            'resource_requirement_forecast' => $resourceForecast,
            'inventory_shortage_forecast' => [
                'flagged_count' => count($shortageItems),
                'items' => $shortageItems,
            ],
            'project_delay_risk' => [
                'evaluated_projects' => $projects->count(),
                'high_risk_count' => $highRiskCount,
                'items' => array_slice($projectRiskItems, 0, 10),
            ],
            'suggested_further_assessments' => $suggestedAssessments,
            'suggested_resource_planning' => $resourcePlanningConsiderations,
            'data_sources' => $dashboard['metadata']['data_sources'] ?? [],
            'assumptions' => [
                'Predictions use deterministic heuristic & time-horizon burn-rate models over scoped IDMS tables.',
                'Actual verified values are displayed alongside estimated projections with ±15% uncertainty.',
            ],
            'limitations_en' => 'Forecasts are statistical decision-support estimates and exclude unrecorded field arrivals or sudden meteorological shifts. Human officer review is mandatory.',
            'limitations_bn' => 'পূর্বাভাসসমূহ পরিসংখ্যানগত অনুমান মাত্র এবং আকস্মিক আবহাওয়া পরিবর্তন বা অনিবন্ধিত সরবরাহ এতে অন্তর্ভুক্ত নয়। কর্মকর্তার অনুমোদন বাধ্যতামূলক।',
        ];

        if ($persistSnapshots) {
            $this->persistForecastSnapshots($actor, $context, $result, $config);
        }

        return $result;
    }

    public function acknowledgeSnapshot(User $actor, AiDecisionSnapshot $snapshot, string $reviewStatus, ?string $notes = null): AiDecisionSnapshot
    {
        $oldStatus = $snapshot->review_status;

        $snapshot->update([
            'review_status' => $reviewStatus,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ]);

        AuditLog::log(
            'AI_SNAPSHOT_REVIEWED',
            'ai.ai_decision_snapshots',
            $snapshot->id,
            ['review_status' => $oldStatus],
            ['review_status' => $reviewStatus, 'review_notes' => $notes],
            $actor,
            $snapshot->administrative_unit_id ?? $actor->administrative_unit_id,
            ['module_code' => 'ai', 'event_type' => 'VERIFICATION']
        );

        return $snapshot->fresh();
    }

    protected function persistForecastSnapshots(User $actor, array $context, array $forecast, $config): void
    {
        $unitId = $context['requested_unit']?->id ?? $actor->administrative_unit_id;

        if (($forecast['inventory_shortage_forecast']['flagged_count'] ?? 0) > 0) {
            AiDecisionSnapshot::create([
                'snapshot_no' => 'AI-SNP-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
                'category' => 'INVENTORY_SHORTAGE',
                'severity' => 'WARNING',
                'title_en' => 'Inventory Shortage Horizon Advisory',
                'title_bn' => 'গুদাম মজুদ ঘাটতি পূর্বাভাস সতর্কতা',
                'advisory_status' => 'DRAFT_ADVISORY',
                'review_status' => AiDecisionSnapshot::REVIEW_PENDING,
                'actual_basis_json' => [
                    'available_stock_qty' => $forecast['relief_demand_forecast']['actual_available_warehouse_units'],
                ],
                'forecast_metrics_json' => [
                    'flagged_count' => $forecast['inventory_shortage_forecast']['flagged_count'],
                    'items' => array_slice($forecast['inventory_shortage_forecast']['items'], 0, 5),
                ],
                'confidence_score' => 0.82,
                'data_sources_json' => ['logistics.warehouses', 'logistics.warehouse_inventories', 'logistics.commodities'],
                'assumptions_json' => $forecast['assumptions'],
                'limitations_json' => [$forecast['limitations_en']],
                'provider_name' => $config->active_provider,
                'model_version' => $config->active_model_version,
                'administrative_unit_id' => $unitId,
                'organization_id' => $actor->organization_id,
                'generated_by' => $actor->id,
            ]);
        }

        if (($forecast['project_delay_risk']['high_risk_count'] ?? 0) > 0) {
            AiDecisionSnapshot::create([
                'snapshot_no' => 'AI-SNP-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
                'category' => 'PROJECT_DELAY_RISK',
                'severity' => 'WARNING',
                'title_en' => 'Project Delay Risk Indicator',
                'title_bn' => 'প্রকল্প বিলম্ব ঝুঁকি সূচক',
                'advisory_status' => 'DRAFT_ADVISORY',
                'review_status' => AiDecisionSnapshot::REVIEW_PENDING,
                'actual_basis_json' => [
                    'evaluated_projects' => $forecast['project_delay_risk']['evaluated_projects'],
                ],
                'forecast_metrics_json' => [
                    'high_risk_count' => $forecast['project_delay_risk']['high_risk_count'],
                    'items' => array_slice($forecast['project_delay_risk']['items'], 0, 5),
                ],
                'confidence_score' => 0.80,
                'data_sources_json' => ['project.projects'],
                'assumptions_json' => $forecast['assumptions'],
                'limitations_json' => [$forecast['limitations_en']],
                'provider_name' => $config->active_provider,
                'model_version' => $config->active_model_version,
                'administrative_unit_id' => $unitId,
                'organization_id' => $actor->organization_id,
                'generated_by' => $actor->id,
            ]);
        }
    }
}
