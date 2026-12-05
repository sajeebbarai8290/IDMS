<?php

namespace App\Modules\Ai\Services;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Core\Services\AdministrativeScopeService;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Models\AiQueryLog;
use App\Modules\DamageAssessment\Models\DamageAssessment;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Project\Models\Project;
use App\Modules\Reporting\Services\ReportingAggregationService;
use App\Modules\Reporting\Services\ReportingScopeAndFilterService;
use App\Modules\Warehouse\Models\Warehouse;
use App\Modules\Warehouse\Models\WarehouseInventory;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Controlled Natural Language Query Engine (Requirements 4, 5, 10, 11).
 *
 * Security Invariants:
 * - Zero unrestricted AI-generated SQL; executes strictly whitelisted parameterized query tools.
 * - Prompt-injection, SQL-injection, and PII-extraction inputs are blocked and audited.
 * - Strictly enforces 7-tier jurisdiction scoping & organization isolation.
 * - External partners receive strictly anonymized/aggregated data only.
 */
class ControlledQueryEngine
{
    public const ALLOWED_TOOLS = [
        'ACTIVE_DISASTERS_BY_TYPE',
        'AFFECTED_BENEFICIARIES',
        'HIGHEST_DAMAGE_DISTRICTS',
        'RELIEF_DISTRIBUTION_PROGRESS',
        'WAREHOUSE_LOW_STOCK',
        'DELAYED_PROJECTS',
        'EXECUTIVE_SCOPE_SUMMARY',
    ];

    public function __construct(
        protected AiDataSanitizer $sanitizer,
        protected AiProviderManager $providerManager,
        protected ReportingAggregationService $aggregationService,
        protected ReportingScopeAndFilterService $scopeFilter,
        protected AdministrativeScopeService $scopeService
    ) {}

    /**
     * @throws AuthorizationException|ValidationException|AiProviderException
     */
    public function execute(User $actor, string $rawQuestion, array $rawFilters = []): array
    {
        $startedAt = microtime(true);
        $config = $this->providerManager->assertFeatureEnabled('enable_nl_search');

        if (mb_strlen(trim($rawQuestion)) > (int) $config->max_query_length) {
            throw ValidationException::withMessages([
                'query' => [sprintf('Query exceeds maximum permitted length of %d characters.', $config->max_query_length)],
            ]);
        }

        $this->providerManager->enforceUserRateLimit($actor, $config);

        $sanitized = $this->sanitizer->sanitizeText($rawQuestion);
        $cleanQuestion = $sanitized['sanitized_text'];
        $detectedLang = $this->sanitizer->detectLanguage($cleanQuestion);

        // 1. Prompt Injection / SQL Injection / PII Extraction Guard
        if ($config->prompt_injection_guard) {
            $inspection = $this->sanitizer->inspectInput($rawQuestion);
            if (!$inspection['safe']) {
                $this->recordQueryLog($actor, [
                    'sanitized_question' => $cleanQuestion,
                    'detected_language' => $detectedLang,
                    'intent_code' => 'REJECTED_UNSAFE_INPUT',
                    'execution_status' => AiQueryLog::STATUS_BLOCKED_INJECTION,
                    'controlled_tool_name' => null,
                    'applied_scope_json' => ['tier_level' => $actor->getAdministrativeScope()['tier_level'] ?? 'UNKNOWN'],
                    'result_summary_en' => $inspection['reason_en'],
                    'result_summary_bn' => $inspection['reason_bn'],
                    'provider_name' => $config->active_provider,
                    'model_version' => $config->active_model_version,
                    'latency_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    'pii_masked_count' => $sanitized['masked_count'],
                    'security_flags_json' => ['violation' => $inspection['violation_code']],
                ]);

                AuditLog::log(
                    'AI_QUERY_BLOCKED',
                    'ai.ai_query_logs',
                    null,
                    null,
                    [
                        'violation_code' => $inspection['violation_code'],
                        'sanitized_question' => mb_substr($cleanQuestion, 0, 200),
                    ],
                    $actor,
                    $actor->administrative_unit_id,
                    ['module_code' => 'ai', 'event_type' => 'SECURITY', 'severity' => 'HIGH']
                );

                throw ValidationException::withMessages([
                    'query' => [$inspection['reason_en']],
                ]);
            }
        }

        // 2. Resolve caller's base scope & filters
        $context = $this->scopeFilter->resolveContext($actor, $rawFilters);

        // 3. Check if question explicitly targets a named Division/District/Upazila outside actor scope
        $mentionedUnit = $this->detectMentionedAdministrativeUnit($cleanQuestion);
        if ($mentionedUnit) {
            if (!$this->scopeService->canAccessScope($actor, (string) $mentionedUnit->ancestry_path)) {
                $this->recordQueryLog($actor, [
                    'sanitized_question' => $cleanQuestion,
                    'detected_language' => $detectedLang,
                    'intent_code' => 'SCOPE_VIOLATION',
                    'execution_status' => AiQueryLog::STATUS_BLOCKED_POLICY,
                    'controlled_tool_name' => null,
                    'applied_scope_json' => [
                        'requested_unit' => $mentionedUnit->name_en,
                        'actor_tier' => $actor->getAdministrativeScope()['tier_level'] ?? 'UNKNOWN',
                    ],
                    'result_summary_en' => 'Access denied: requested administrative area lies outside your authorized jurisdiction.',
                    'result_summary_bn' => 'প্রবেশাধিকার প্রত্যাখ্যাত: অনুরোধকৃত এলাকা আপনার অনুমোদিত অধিক্ষেত্রের বাইরে।',
                    'provider_name' => $config->active_provider,
                    'model_version' => $config->active_model_version,
                    'latency_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    'pii_masked_count' => $sanitized['masked_count'],
                    'security_flags_json' => ['violation' => 'CROSS_JURISDICTION_QUERY', 'target_unit_id' => $mentionedUnit->id],
                ]);

                AuditLog::log(
                    'AI_SCOPE_VIOLATION',
                    'ai.ai_query_logs',
                    null,
                    null,
                    [
                        'target_unit_id' => $mentionedUnit->id,
                        'target_unit_name' => $mentionedUnit->name_en,
                    ],
                    $actor,
                    $actor->administrative_unit_id,
                    ['module_code' => 'ai', 'event_type' => 'SECURITY', 'severity' => 'HIGH']
                );

                throw new AuthorizationException(
                    sprintf('Unauthorized AI query: %s lies outside your assigned administrative jurisdiction.', $mentionedUnit->name_en)
                );
            }

            // Narrow query scope cleanly to the authorized mentioned unit
            $context = $this->scopeFilter->resolveContext($actor, array_merge($rawFilters, [
                'administrative_unit_id' => $mentionedUnit->id,
            ]));
        }

        // 4. Classify NL intent via active AiProviderInterface (fails safely on provider outage)
        $provider = $this->providerManager->resolveProvider($config);
        try {
            $classification = $provider->classifyNaturalLanguageIntent($cleanQuestion, self::ALLOWED_TOOLS);
        } catch (AiProviderException $e) {
            $this->recordQueryLog($actor, [
                'sanitized_question' => $cleanQuestion,
                'detected_language' => $detectedLang,
                'intent_code' => 'PROVIDER_ERROR',
                'execution_status' => AiQueryLog::STATUS_PROVIDER_ERROR,
                'provider_name' => $provider->getProviderName(),
                'model_version' => $provider->getModelVersion(),
                'latency_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'pii_masked_count' => $sanitized['masked_count'],
                'security_flags_json' => ['error_code' => $e->errorCode],
            ]);
            throw $e;
        }

        $tool = in_array($classification['tool'] ?? '', self::ALLOWED_TOOLS, true)
            ? $classification['tool']
            : 'EXECUTIVE_SCOPE_SUMMARY';
        $params = is_array($classification['params'] ?? null) ? $classification['params'] : [];
        $confidence = (float) ($classification['confidence'] ?? 0.85);

        // 5. Execute strictly whitelisted parameterized query tool
        $toolOutput = match ($tool) {
            'ACTIVE_DISASTERS_BY_TYPE' => $this->runActiveDisastersTool($context, $params),
            'AFFECTED_BENEFICIARIES' => $this->runAffectedBeneficiariesTool($actor, $context, $params),
            'HIGHEST_DAMAGE_DISTRICTS' => $this->runHighestDamageDistrictsTool($actor, $context, $rawFilters),
            'RELIEF_DISTRIBUTION_PROGRESS' => $this->runReliefDistributionTool($actor, $context, $rawFilters),
            'WAREHOUSE_LOW_STOCK' => $this->runLowStockWarehousesTool($context),
            'DELAYED_PROJECTS' => $this->runDelayedProjectsTool($context),
            default => $this->runExecutiveOverviewTool($actor, $context, $rawFilters),
        };

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
        $scopeMeta = [
            'is_national' => $context['is_national'],
            'is_external_partner_anonymized' => $context['is_external_partner'],
            'tier_level' => $context['scope_summary']['tier_level'] ?? 'NATIONAL',
            'name_en' => $context['scope_summary']['name_en'] ?? 'National',
            'name_bn' => $context['scope_summary']['name_bn'] ?? 'জাতীয় পর্যায়',
        ];

        $log = $this->recordQueryLog($actor, [
            'sanitized_question' => $cleanQuestion,
            'detected_language' => $detectedLang,
            'intent_code' => $tool,
            'execution_status' => AiQueryLog::STATUS_COMPLETED,
            'controlled_tool_name' => $tool,
            'applied_scope_json' => $scopeMeta,
            'result_summary_en' => $toolOutput['answer_en'],
            'result_summary_bn' => $toolOutput['answer_bn'],
            'result_payload_json' => [
                'metrics' => $toolOutput['metrics'] ?? [],
                'rows' => $toolOutput['rows'] ?? [],
            ],
            'data_sources_json' => $toolOutput['data_sources'],
            'limitations_json' => [$toolOutput['limitations_en'], $toolOutput['limitations_bn']],
            'confidence_score' => $confidence,
            'provider_name' => $provider->getProviderName(),
            'model_version' => $provider->getModelVersion(),
            'latency_ms' => $latencyMs,
            'pii_masked_count' => $sanitized['masked_count'],
            'security_flags_json' => [
                'pii_masked_types' => $sanitized['masked_types'],
                'sql_execution_mode' => 'WHITELISTED_PARAMETERIZED_ONLY',
            ],
        ]);

        AuditLog::log(
            'AI_ANALYTICS_QUERY',
            'ai.ai_query_logs',
            $log->id,
            null,
            [
                'query_code' => $log->query_code,
                'intent_code' => $tool,
                'pii_masked_count' => $sanitized['masked_count'],
                'scope_tier' => $scopeMeta['tier_level'],
            ],
            $actor,
            $actor->administrative_unit_id,
            ['module_code' => 'ai', 'event_type' => 'SYSTEM']
        );

        return [
            'query_id' => $log->id,
            'query_code' => $log->query_code,
            'query' => $cleanQuestion,
            'detected_language' => $detectedLang,
            'matched_tool' => $tool,
            'matched_topics' => [$tool],
            'answer_en' => $toolOutput['answer_en'],
            'answer_bn' => $toolOutput['answer_bn'],
            'metrics' => $toolOutput['metrics'] ?? [],
            'rows' => $toolOutput['rows'] ?? [],
            'is_estimate' => false,
            'advisory_status' => 'DRAFT_ADVISORY',
            'requires_human_authorization' => true,
            'confidence_score' => $confidence,
            'provider_name' => $provider->getProviderName(),
            'model_name' => $provider->getModelName(),
            'model_version' => $provider->getModelVersion(),
            'pii_masked_count' => $sanitized['masked_count'],
            'scope' => $scopeMeta,
            'reporting_period' => [
                'from' => $context['date_from'],
                'to' => $context['date_to'],
            ],
            'data_sources' => $toolOutput['data_sources'],
            'limitations_en' => $toolOutput['limitations_en'],
            'limitations_bn' => $toolOutput['limitations_bn'],
            'latency_ms' => $latencyMs,
            'answered_at' => now()->toIso8601String(),
        ];
    }

    protected function runActiveDisastersTool(array $context, array $params): array
    {
        $type = !empty($params['disaster_type']) ? strtoupper((string) $params['disaster_type']) : null;
        $activePhases = [
            DisasterEvent::PHASE_REPORTED,
            DisasterEvent::PHASE_UNDER_ASSESSMENT,
            DisasterEvent::PHASE_VERIFIED,
            DisasterEvent::PHASE_ACTIVE,
            DisasterEvent::PHASE_RESPONSE_ONGOING,
        ];

        $query = $this->aggregationService->scopedDisastersQuery($context)
            ->with('impact')
            ->whereIn('lifecycle_phase', $activePhases)
            ->when($type, fn ($q, $t) => $q->where('disaster_type', $t))
            ->orderByDesc('declaration_date');

        $events = $query->limit(25)->get([
            'id',
            'disaster_code',
            'name_en',
            'name_bn',
            'disaster_type',
            'severity_level',
            'lifecycle_phase',
            'declaration_date',
            'is_emergency_declared',
        ]);

        $totalAffectedPop = (int) $events->sum(fn ($e) => (int) ($e->impact?->affected_population ?? 0));
        $typeLabel = $type ? strtolower($type) : 'disaster';
        $typeLabelBn = match ($type) {
            'FLOOD' => 'বন্যা',
            'CYCLONE' => 'ঘূর্ণিঝড়',
            default => 'দুর্যোগ',
        };

        $rows = $events->map(fn ($e) => [
            'disaster_code' => $e->disaster_code,
            'name_en' => $e->name_en,
            'name_bn' => $e->name_bn,
            'disaster_type' => $e->disaster_type,
            'severity_level' => $e->severity_level,
            'lifecycle_phase' => $e->lifecycle_phase,
            'affected_population' => (int) ($e->impact?->affected_population ?? 0),
            'is_emergency_declared' => (bool) $e->is_emergency_declared,
        ])->values()->all();

        return [
            'answer_en' => sprintf(
                'Found %d active %s event(s) in %s affecting a reported %s people.',
                $events->count(),
                $typeLabel,
                $context['scope_summary']['name_en'] ?? 'National',
                number_format($totalAffectedPop)
            ),
            'answer_bn' => sprintf(
                '%s অধিক্ষেত্রে %dটি সক্রিয় %s ঘটনা পাওয়া গেছে, যাতে মোট %s জন মানুষ ক্ষতিগ্রস্ত হিসেবে নথিভুক্ত।',
                $context['scope_summary']['name_bn'] ?? 'জাতীয় পর্যায়ে',
                $events->count(),
                $typeLabelBn,
                number_format($totalAffectedPop)
            ),
            'metrics' => [
                'active_count' => $events->count(),
                'disaster_type_filter' => $type ?? 'ALL',
                'reported_affected_population' => $totalAffectedPop,
            ],
            'rows' => $rows,
            'data_sources' => ['disaster.disaster_events', 'disaster.disaster_impacts', 'disaster.disaster_locations'],
            'limitations_en' => 'Shows active disaster events within your authorized administrative scope; closed events are excluded.',
            'limitations_bn' => 'এখানে কেবল আপনার অনুমোদিত অধিক্ষেত্রের চলমান/সক্রিয় দুর্যোগ প্রদর্শিত হয়েছে।',
        ];
    }

    protected function runAffectedBeneficiariesTool(User $actor, array $context, array $params): array
    {
        $type = !empty($params['disaster_type']) ? strtoupper((string) $params['disaster_type']) : null;
        $disasterIds = $this->aggregationService->scopedDisastersQuery($context)
            ->when($type, fn ($q, $t) => $q->where('disaster_type', $t))
            ->pluck('id');

        $impactPop = 0;
        $impactHh = 0;
        if ($disasterIds->isNotEmpty()) {
            $impacts = \App\Modules\Disaster\Models\DisasterImpact::whereIn('disaster_event_id', $disasterIds)
                ->get(['affected_population', 'affected_households']);
            $impactPop = (int) $impacts->sum('affected_population');
            $impactHh = (int) $impacts->sum('affected_households');
        }

        $hhQuery = $this->aggregationService->scopedHouseholdsQuery($context);
        if ($type && $disasterIds->isNotEmpty()) {
            $hhQuery->whereHas('disasterEligibilities', fn ($q) => $q->whereIn('disaster_event_id', $disasterIds));
        }

        $totalHh = (clone $hhQuery)->count();
        $approvedHh = (clone $hhQuery)->where('verification_status', 'APPROVED')->count();
        $highVuln = (clone $hhQuery)->where('vulnerability_score', '>=', 60)->count();

        return [
            'answer_en' => sprintf(
                'In %s, scoped %s disaster impacts report %s affected people (%s households); %d enrolled beneficiary household(s) match (%d approved, %d high-vulnerability). Personal PII is masked.',
                $context['scope_summary']['name_en'] ?? 'National',
                $type ? strtolower($type) : 'all',
                number_format($impactPop),
                number_format($impactHh),
                $totalHh,
                $approvedHh,
                $highVuln
            ),
            'answer_bn' => sprintf(
                '%s অধিক্ষেত্রে নথিভুক্ত প্রভাব অনুযায়ী %s জন মানুষ (%sটি পরিবার) ক্ষতিগ্রস্ত; নিবন্ধিত উপকারভোগী পরিবার %dটি (%dটি অনুমোদিত, %dটি অতি ঝুঁকিপূর্ণ)। ব্যক্তিগত তথ্য গোপন রাখা হয়েছে।',
                $context['scope_summary']['name_bn'] ?? 'জাতীয় পর্যায়ে',
                number_format($impactPop),
                number_format($impactHh),
                $totalHh,
                $approvedHh,
                $highVuln
            ),
            'metrics' => [
                'impact_affected_population' => $impactPop,
                'impact_affected_households' => $impactHh,
                'enrolled_households_matched' => $totalHh,
                'approved_households' => $approvedHh,
                'high_vulnerability_households' => $highVuln,
            ],
            'rows' => [],
            'data_sources' => ['beneficiary.households', 'beneficiary.household_disaster_eligibilities', 'disaster.disaster_impacts'],
            'limitations_en' => 'Aggregated counts only; individual NIDs, names, and phone numbers are stripped by privacy policy. External partners only see approved households.',
            'limitations_bn' => 'গোপনীয়তা নীতি অনুযায়ী কেবল সমষ্টিগত সংখ্যা প্রদর্শিত হয়েছে; কোনো ব্যক্তিগত এনআইডি বা নাম প্রদর্শিত হয়নি।',
        ];
    }

    protected function runHighestDamageDistrictsTool(User $actor, array $context, array $rawFilters): array
    {
        $filters = $rawFilters;
        if (!empty($context['requested_unit'])) {
            $filters['administrative_unit_id'] = $context['requested_unit']->id;
        }
        $filters['tier_level'] = 'DISTRICT';

        $geo = $this->aggregationService->getGeographicalAnalytics($actor, $filters);
        $topDistricts = collect($geo['rows'] ?? [])
            ->filter(fn ($r) => ($r['verified_damage_loss_bdt'] ?? 0) > 0 || ($r['unverified_damage_loss_bdt'] ?? 0) > 0)
            ->sortByDesc('verified_damage_loss_bdt')
            ->take(5)
            ->values();

        if ($topDistricts->isEmpty()) {
            $topDistricts = collect($geo['rows'] ?? [])->sortByDesc('unverified_damage_loss_bdt')->take(5)->values();
        }

        $rows = $topDistricts->map(fn ($r) => [
            'district_en' => $r['name_en'],
            'district_bn' => $r['name_bn'],
            'verified_damage_assessments' => $r['verified_damage_assessments'],
            'verified_damage_loss_bdt' => $r['verified_damage_loss_bdt'],
            'unverified_damage_assessments' => $context['is_external_partner'] ? 0 : $r['unverified_damage_assessments'],
            'unverified_damage_loss_bdt' => $context['is_external_partner'] ? 0.0 : $r['unverified_damage_loss_bdt'],
        ])->all();

        $top = $topDistricts->first();
        $answerEn = $top
            ? sprintf(
                'Highest reported verified damage in scope is %s (BDT %s verified; %d verified D-Form(s)). Verified and unverified D-Forms are tracked separately.',
                $top['name_en'],
                number_format((float) $top['verified_damage_loss_bdt'], 2),
                $top['verified_damage_assessments']
            )
            : 'No verified or draft damage assessments found in the current scope.';

        $answerBn = $top
            ? sprintf(
                'অধিক্ষেত্রে সর্বোচ্চ যাচাইকৃত ক্ষয়ক্ষতি %s জেলায় (৳ %s; %dটি যাচাইকৃত ডি-ফর্ম)। খসড়া অনুমান পৃথক রাখা হয়েছে।',
                $top['name_bn'] ?? $top['name_en'],
                number_format((float) $top['verified_damage_loss_bdt'], 2),
                $top['verified_damage_assessments']
            )
            : 'বর্তমান অধিক্ষেত্রে কোনো ক্ষয়ক্ষতি নিরূপণ প্রতিবেদন পাওয়া যায়নি।';

        return [
            'answer_en' => $answerEn,
            'answer_bn' => $answerBn,
            'metrics' => [
                'districts_ranked' => count($rows),
            ],
            'rows' => $rows,
            'data_sources' => ['damage.damage_assessments', 'core.administrative_units'],
            'limitations_en' => 'Rankings prioritize verified/approved D-Forms; unverified draft assessments are excluded from official loss totals.',
            'limitations_bn' => 'তালিকায় যাচাইকৃত ডি-ফর্ম অগ্রাধিকার পেয়েছে; অযাচাইকৃত খসড়া প্রতিবেদন পৃথকভাবে দেখানো হয়েছে।',
        ];
    }

    protected function runReliefDistributionTool(User $actor, array $context, array $rawFilters): array
    {
        $filters = $rawFilters;
        if (!empty($context['requested_unit'])) {
            $filters['administrative_unit_id'] = $context['requested_unit']->id;
        }

        $dashboard = $this->aggregationService->getCentralDashboard($actor, $filters);
        $r = $dashboard['modules']['relief'] ?? [];
        $scopeNameEn = $dashboard['metadata']['scope']['name_en'] ?? 'Selected Scope';
        $scopeNameBn = $dashboard['metadata']['scope']['name_bn'] ?? 'নির্বাচিত অধিক্ষেত্র';

        return [
            'answer_en' => sprintf(
                'Relief distribution in %s: %.2f of %.2f allocated units physically distributed (%.1f%% progress) across %d requisition(s) and %d issued voucher(s).',
                $scopeNameEn,
                (float) ($r['total_distributed_qty'] ?? 0),
                (float) ($r['total_allocated_qty'] ?? 0),
                (float) ($r['distribution_progress_pct'] ?? 0),
                (int) ($r['total_requisitions'] ?? 0),
                (int) ($r['vouchers_issued'] ?? 0)
            ),
            'answer_bn' => sprintf(
                '%s-এ ত্রাণ বিতরণ অগ্রগতি: বরাদ্দকৃত %.2f ইউনিটের মধ্যে %.2f ইউনিট বিতরণ সম্পন্ন (%.1f%%); মোট চাহিদাপত্র %dটি এবং ইস্যুকৃত ভাউচার %dটি।',
                $scopeNameBn,
                (float) ($r['total_allocated_qty'] ?? 0),
                (float) ($r['total_distributed_qty'] ?? 0),
                (float) ($r['distribution_progress_pct'] ?? 0),
                (int) ($r['total_requisitions'] ?? 0),
                (int) ($r['vouchers_issued'] ?? 0)
            ),
            'metrics' => [
                'total_requisitions' => (int) ($r['total_requisitions'] ?? 0),
                'pending_requisitions' => (int) ($r['pending_requisitions'] ?? 0),
                'total_allocated_qty' => (float) ($r['total_allocated_qty'] ?? 0),
                'total_distributed_qty' => (float) ($r['total_distributed_qty'] ?? 0),
                'distribution_progress_pct' => (float) ($r['distribution_progress_pct'] ?? 0),
                'vouchers_issued' => (int) ($r['vouchers_issued'] ?? 0),
            ],
            'rows' => [],
            'data_sources' => ['logistics.relief_requisitions', 'logistics.relief_allocations', 'distribution.distribution_vouchers'],
            'limitations_en' => 'Distribution progress reflects non-voided handover vouchers committed in the ledger.',
            'limitations_bn' => 'বিতরণ অগ্রগতি কেবল বাতিল না হওয়া বৈধ ভাউচারের উপর ভিত্তি করে গণনা করা হয়েছে।',
        ];
    }

    protected function runLowStockWarehousesTool(array $context): array
    {
        $whQuery = $this->scopeFilter->applyAdminUnitScope(
            Warehouse::query()->with('administrativeUnit:id,name_en,name_bn')->where('is_active', true),
            $context
        );
        $warehouses = $whQuery->get(['id', 'warehouse_code', 'warehouse_name', 'warehouse_name_bn', 'administrative_unit_id', 'tier']);
        $whIds = $warehouses->pluck('id');
        $whMap = $warehouses->keyBy('id');

        $flaggedRows = [];
        if ($whIds->isNotEmpty()) {
            $inventories = WarehouseInventory::query()
                ->with('commodity:id,commodity_code,name_en,name_bn,unit_of_measure,minimum_stock_level')
                ->whereIn('warehouse_id', $whIds)
                ->where('status', WarehouseInventory::STATUS_ACTIVE)
                ->get();

            foreach ($inventories->groupBy(fn ($i) => $i->warehouse_id . '|' . $i->commodity_id) as $group) {
                $first = $group->first();
                $wh = $whMap->get($first->warehouse_id);
                $com = $first->commodity;
                if (!$wh || !$com) {
                    continue;
                }

                $available = (float) $group->sum(fn ($b) => max(0, (float) $b->current_quantity - (float) $b->reserved_quantity));
                $minLevel = (float) ($com->minimum_stock_level ?? 0);

                if ($available <= $minLevel || $available <= 0) {
                    $flaggedRows[] = [
                        'warehouse_code' => $wh->warehouse_code,
                        'warehouse_name' => $context['is_external_partner'] ? 'Scoped Godown (' . $wh->tier . ')' : $wh->warehouse_name,
                        'unit_name_en' => $wh->administrativeUnit?->name_en,
                        'commodity_name_en' => $com->name_en,
                        'commodity_name_bn' => $com->name_bn,
                        'available_qty' => round($available, 2),
                        'minimum_stock_level' => round($minLevel, 2),
                        'unit_of_measure' => $com->unit_of_measure,
                    ];
                }
            }
        }

        return [
            'answer_en' => count($flaggedRows) > 0
                ? sprintf('Identified %d low-stock warehouse/commodity record(s) at or below minimum buffer thresholds in your scope.', count($flaggedRows))
                : 'No active warehouses in your scope are currently below configured minimum stock thresholds.',
            'answer_bn' => count($flaggedRows) > 0
                ? sprintf('আপনার অধিক্ষেত্রে %dটি গুদাম/পণ্যের মজুদ ন্যূনতম বাফার সীমার নিচে শনাক্ত হয়েছে।', count($flaggedRows))
                : 'বর্তমান অধিক্ষেত্রে কোনো গুদামের মজুদ ন্যূনতম সীমার নিচে নেই।',
            'metrics' => [
                'low_stock_items_count' => count($flaggedRows),
                'warehouses_evaluated' => $warehouses->count(),
            ],
            'rows' => array_slice($flaggedRows, 0, 15),
            'data_sources' => ['logistics.warehouses', 'logistics.warehouse_inventories', 'logistics.commodities'],
            'limitations_en' => 'Commodities with minimum_stock_level = 0 only trigger when available stock reaches zero.',
            'limitations_bn' => 'যে পণ্যের ন্যূনতম সীমা ০ নির্ধারিত, তা কেবল মজুদ শূন্য হলে সতর্কতা হিসেবে দেখায়।',
        ];
    }

    protected function runDelayedProjectsTool(array $context): array
    {
        $projects = $this->aggregationService->scopedProjectsQuery($context)
            ->with('administrativeUnit:id,name_en,name_bn')
            ->whereNotIn('status', [Project::STATUS_COMPLETED, Project::STATUS_CLOSED])
            ->where(function ($q) {
                $q->where('is_delayed', true)
                    ->orWhereDate('expected_end_date', '<', now()->toDateString());
            })
            ->orderByDesc('delay_days')
            ->limit(15)
            ->get([
                'id',
                'project_code',
                'title_en',
                'title_bn',
                'administrative_unit_id',
                'status',
                'physical_progress_pct',
                'expected_end_date',
                'is_delayed',
                'delay_days',
            ]);

        $rows = $projects->map(fn ($p) => [
            'project_code' => $p->project_code,
            'title_en' => $p->title_en,
            'title_bn' => $p->title_bn,
            'unit_name_en' => $p->administrativeUnit?->name_en,
            'status' => $p->status,
            'physical_progress_pct' => (float) $p->physical_progress_pct,
            'expected_end_date' => $p->expected_end_date?->toDateString(),
            'delay_days' => (int) ($p->delay_days ?? ($p->expected_end_date ? max(0, Carbon::parse($p->expected_end_date)->diffInDays(now(), false)) : 0)),
        ])->values()->all();

        return [
            'answer_en' => $projects->count() > 0
                ? sprintf('Found %d delayed disaster recovery/rehabilitation project(s) within your authorized scope.', $projects->count())
                : 'No delayed disaster recovery projects were found in your current scope.',
            'answer_bn' => $projects->count() > 0
                ? sprintf('আপনার অনুমোদিত অধিক্ষেত্রে %dটি বিলম্বিত দুর্যোগ পুনরুদ্ধার/পুনর্বাসন প্রকল্প পাওয়া গেছে।', $projects->count())
                : 'বর্তমান অধিক্ষেত্রে কোনো বিলম্বিত প্রকল্প পাওয়া যায়নি।',
            'metrics' => [
                'delayed_projects_count' => $projects->count(),
            ],
            'rows' => $rows,
            'data_sources' => ['project.projects', 'core.administrative_units'],
            'limitations_en' => 'Delay classification combines explicit delay flags and overdue expected_end_date values.',
            'limitations_bn' => 'বিলম্ব চিহ্নিতকরণ নির্ধারিত সময়সীমা অতিক্রম ও প্রকল্প বিলম্ব ফ্ল্যাগের উপর নির্ভরশীল।',
        ];
    }

    protected function runExecutiveOverviewTool(User $actor, array $context, array $rawFilters): array
    {
        $filters = $rawFilters;
        if (!empty($context['requested_unit'])) {
            $filters['administrative_unit_id'] = $context['requested_unit']->id;
        }
        $dashboard = $this->aggregationService->getCentralDashboard($actor, $filters);
        $k = $dashboard['kpis'] ?? [];
        $scopeNameEn = $dashboard['metadata']['scope']['name_en'] ?? 'National';
        $scopeNameBn = $dashboard['metadata']['scope']['name_bn'] ?? 'জাতীয় পর্যায়';

        return [
            'answer_en' => sprintf(
                'Scoped Executive Overview (%s): %d active / %d total disasters, %s affected population, %d/%d approved households, %.1f%% NID verified, %.2f relief units distributed, %.2f warehouse stock available, %d ongoing projects.',
                $scopeNameEn,
                (int) ($k['active_disasters'] ?? 0),
                (int) ($k['total_disasters'] ?? 0),
                number_format((int) ($k['affected_population'] ?? 0)),
                (int) ($k['approved_households'] ?? 0),
                (int) ($k['total_households'] ?? 0),
                (float) ($k['nid_verification_rate_pct'] ?? 0),
                (float) ($k['relief_distributed_qty'] ?? 0),
                (float) ($k['warehouse_available_stock'] ?? 0),
                (int) ($k['ongoing_projects'] ?? 0)
            ),
            'answer_bn' => sprintf(
                'অধিক্ষেত্র সারসংক্ষেপ (%s): %dটি সক্রিয় / %dটি মোট দুর্যোগ, ক্ষতিগ্রস্ত জনসংখ্যা %s জন, %d/%dটি অনুমোদিত পরিবার, %.1f%% এনআইডি যাচাই, %.2f ত্রাণ বিতরণ, %.2f গুদাম মজুদ ও %dটি চলমান প্রকল্প।',
                $scopeNameBn,
                (int) ($k['active_disasters'] ?? 0),
                (int) ($k['total_disasters'] ?? 0),
                number_format((int) ($k['affected_population'] ?? 0)),
                (int) ($k['approved_households'] ?? 0),
                (int) ($k['total_households'] ?? 0),
                (float) ($k['nid_verification_rate_pct'] ?? 0),
                (float) ($k['relief_distributed_qty'] ?? 0),
                (float) ($k['warehouse_available_stock'] ?? 0),
                (int) ($k['ongoing_projects'] ?? 0)
            ),
            'metrics' => $k,
            'rows' => [],
            'data_sources' => $dashboard['metadata']['data_sources'] ?? [],
            'limitations_en' => 'Read-only scoped aggregation over live IDMS tables; PII is excluded and human authorization is required for operational decisions.',
            'limitations_bn' => 'এটি অনুমোদিত অধিক্ষেত্রের পঠনযোগ্য বিশ্লেষণ; ব্যক্তিগত তথ্য (PII) গোপন রাখা হয়েছে।',
        ];
    }

    /**
     * Detect if the user explicitly named a Division, District, or Upazila in the NL query.
     */
    protected function detectMentionedAdministrativeUnit(string $question): ?AdministrativeUnit
    {
        $qLower = mb_strtolower($question);
        $cacheKey = 'ai:admin_units_lookup:' . \Illuminate\Support\Facades\DB::getDriverName() . ':' . AdministrativeUnit::count();
        $units = \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, function () {
            return AdministrativeUnit::query()
                ->whereIn('tier_level', ['DIVISION', 'DISTRICT', 'UPAZILA'])
                ->where('is_active', true)
                ->orderByRaw("CASE tier_level WHEN 'UPAZILA' THEN 1 WHEN 'DISTRICT' THEN 2 ELSE 3 END")
                ->get(['id', 'name_en', 'name_bn', 'tier_level', 'ancestry_path']);
        });

        foreach ($units as $unit) {
            $nameEn = mb_strtolower(trim((string) $unit->name_en));
            // Strip common suffixes like "district" / "division" / "upazila"
            $shortEn = trim(str_replace(['district', 'division', 'upazila'], '', $nameEn));
            if ($shortEn !== '' && mb_strlen($shortEn) >= 3 && preg_match('/\b' . preg_quote($shortEn, '/') . '\b/iu', $qLower) === 1) {
                return $unit;
            }
            $nameBn = trim((string) $unit->name_bn);
            if ($nameBn !== '' && mb_strlen($nameBn) >= 2 && str_contains($question, $nameBn)) {
                return $unit;
            }
        }

        return null;
    }

    protected function recordQueryLog(User $actor, array $attributes): AiQueryLog
    {
        return AiQueryLog::create(array_merge([
            'query_code' => 'AIQ-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(5)),
            'user_id' => $actor->id,
            'administrative_unit_id' => $actor->administrative_unit_id,
            'organization_id' => $actor->organization_id,
            'created_at' => now(),
        ], $attributes));
    }
}
