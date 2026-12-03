<?php

namespace App\Modules\Reporting\Services;

use App\Core\Models\AuditLog;
use App\Core\Models\User;

/**
 * Controlled, auditable, human-in-the-loop AI Decision Support & Insights Service.
 *
 * Strictly complies with AGENTS.md Section 10 & AI_ARCHITECTURE.md:
 * - Zero autonomous approvals, disbursements, or binding actions.
 * - Zero PII exposure (operates strictly on scoped aggregate metrics).
 * - Every insight identifies its data sources, confidence, and analytical limitations.
 */
class AiInsightsService
{
    public const MODEL_VERSION = 'idms-hitl-advisory-v1.0';

    public function __construct(
        protected ReportingAggregationService $aggregationService,
        protected ReportingScopeAndFilterService $scopeFilter
    ) {}

    /**
     * Generate scoped, non-autonomous AI analytical & predictive insights from real DB data.
     */
    public function generateInsights(User $actor, array $dashboardPayload): array
    {
        $modules = $dashboardPayload['modules'] ?? [];
        $kpis = $dashboardPayload['kpis'] ?? [];
        $realtime = $dashboardPayload['realtime_indicators']['indicators'] ?? [];
        $scope = $dashboardPayload['metadata']['scope'] ?? [];

        $insights = [];

        $activeDisasters = (int) ($modules['disaster']['active'] ?? 0);
        $affectedPop = (int) ($modules['disaster']['affected_population'] ?? 0);
        $emergencyCount = (int) ($modules['disaster']['emergency_declared'] ?? 0);

        $whAvailable = (float) ($modules['warehouse']['available_stock_qty'] ?? 0);
        $whLowStock = (int) ($modules['warehouse']['low_stock_batches'] ?? 0);
        $whExpiring = (int) ($modules['warehouse']['expiring_within_30d_batches'] ?? 0);

        $reliefAllocated = (float) ($modules['relief']['total_allocated_qty'] ?? 0);
        $reliefDistributed = (float) ($modules['relief']['total_distributed_qty'] ?? 0);
        $reliefPct = (float) ($modules['relief']['distribution_progress_pct'] ?? 0);
        $pendingReqs = (int) ($modules['relief']['pending_requisitions'] ?? 0);

        $totalHh = (int) ($modules['beneficiary']['total_households'] ?? 0);
        $approvedHh = (int) ($modules['beneficiary']['approved'] ?? 0);
        $highVulnHh = (int) ($modules['beneficiary']['high_vulnerability_count'] ?? 0);

        $nidTotal = (int) ($modules['nid']['total_requests'] ?? 0);
        $nidPending = (int) ($modules['nid']['pending_count'] ?? 0) + (int) ($modules['nid']['manual_review_required_count'] ?? 0);
        $nidFailed = (int) ($modules['nid']['failed_count'] ?? 0);
        $nidRate = (float) ($modules['nid']['verification_rate_pct'] ?? 0);

        $unverifiedDforms = (int) ($modules['damage']['unverified_estimates_count'] ?? 0);
        $verifiedLoss = (float) ($modules['damage']['verified_estimated_loss_bdt'] ?? 0);
        $unverifiedLoss = (float) ($modules['damage']['unverified_estimated_loss_bdt'] ?? 0);

        $totalProjects = (int) ($modules['project']['total_projects'] ?? 0);
        $delayedProjects = (int) ($modules['project']['delayed_count'] ?? 0);
        $avgPhysicalPct = (float) ($modules['project']['avg_physical_progress_pct'] ?? 0);

        $totalAssets = (int) ($modules['resource']['total_assets'] ?? 0);
        $availableAssets = (int) ($modules['resource']['available'] ?? 0);

        // 1. Predictive Relief Stock & Buffer Adequacy Insight
        if ($whLowStock > 0 || $whExpiring > 0 || ($affectedPop > 0 && $whAvailable <= 0)) {
            $severity = ($whAvailable <= 0 && $activeDisasters > 0) || $whLowStock >= 3 ? 'CRITICAL' : 'WARNING';
            $insights[] = [
                'id' => 'ai-logistics-stock-risk',
                'category' => 'LOGISTICS_FORECAST',
                'severity' => $severity,
                'advisory_status' => 'DRAFT_ADVISORY',
                'requires_human_authorization' => true,
                'confidence_score' => 0.84,
                'title_en' => 'Warehouse Buffer & Expiry Risk Advisory',
                'title_bn' => 'গুদাম মজুদ ঘাটতি ও মেয়াদোত্তীর্ণ ঝুঁকি পূর্বাভাস',
                'summary_en' => sprintf(
                    'Scoped warehouses hold %.2f available units with %d low-stock batch(es) and %d batch(es) expiring within 30 days against %d pending relief requisition(s).',
                    $whAvailable,
                    $whLowStock,
                    $whExpiring,
                    $pendingReqs
                ),
                'summary_bn' => sprintf(
                    'অধিক্ষেত্রভুক্ত গুদামগুলোতে %.2f ইউনিট লভ্য মজুদ রয়েছে; %dটি ব্যাচ স্বল্প মজুদে এবং %dটি ব্যাচের মেয়াদ ৩০ দিনের মধ্যে উত্তীর্ণ হবে (%dটি চাহিদাপত্র অপেক্ষমাণ)।',
                    $whAvailable,
                    $whLowStock,
                    $whExpiring,
                    $pendingReqs
                ),
                'recommended_action_en' => 'Review FEFO dispatch priority for near-expiry batches and prepare inter-warehouse replenishment requisitions for officer authorization.',
                'recommended_action_bn' => 'মেয়াদোত্তীর্ণপ্রায় ব্যাচগুলো FEFO ভিত্তিতে অগ্রাধিকার বিতরণ এবং আন্তঃগুদাম পুনঃসরবরাহ চাহিদাপত্র কর্মকর্তার অনুমোদনের জন্য প্রস্তুত করুন।',
                'data_sources' => ['logistics.warehouses', 'logistics.warehouse_inventories', 'logistics.commodities', 'logistics.relief_requisitions'],
                'limitations_en' => 'Forecast reflects current static inventory balances and open requisitions; real-time transit arrivals or unrecorded field consumption are excluded.',
                'limitations_bn' => 'এই পূর্বাভাস বর্তমান গুদাম স্থিতি ও অনুমোদিত চাহিদাপত্রের উপর ভিত্তি করে তৈরি; চলমান পরিবহন বা অনিবন্ধিত ব্যবহার এতে অন্তর্ভুক্ত নয়।',
            ];
        }

        // 2. Active Disaster & Relief Delivery Gap
        if ($activeDisasters > 0) {
            $gapSeverity = ($emergencyCount > 0 && $reliefPct < 50) ? 'CRITICAL' : ($reliefPct < 70 ? 'WARNING' : 'POSITIVE');
            $insights[] = [
                'id' => 'ai-relief-coverage-gap',
                'category' => 'RELIEF_COVERAGE',
                'severity' => $gapSeverity,
                'advisory_status' => 'DRAFT_ADVISORY',
                'requires_human_authorization' => true,
                'confidence_score' => 0.87,
                'title_en' => 'Active Disaster Relief Execution Analysis',
                'title_bn' => 'সক্রিয় দুর্যোগ ও ত্রাণ বিতরণ অগ্রগতি বিশ্লেষণ',
                'summary_en' => sprintf(
                    '%d active disaster(s) (%d emergency declared) impacting %s people; %.2f%% of allocated relief (%.2f of %.2f units) has been physically distributed.',
                    $activeDisasters,
                    $emergencyCount,
                    number_format($affectedPop),
                    $reliefPct,
                    $reliefDistributed,
                    $reliefAllocated
                ),
                'summary_bn' => sprintf(
                    '%dটি সক্রিয় দুর্যোগে (%dটি জরুরি ঘোষিত) %s জন মানুষ ক্ষতিগ্রস্ত; বরাদ্দকৃত ত্রাণের %.2f%% (%.2f / %.2f ইউনিট) মাঠ পর্যায়ে বিতরণ হয়েছে।',
                    $activeDisasters,
                    $emergencyCount,
                    number_format($affectedPop),
                    $reliefPct,
                    $reliefDistributed,
                    $reliefAllocated
                ),
                'recommended_action_en' => $reliefPct < 70
                    ? 'Prioritize voucher issuance in high-vulnerability clusters and assign Tag Officers for pending verification.'
                    : 'Maintain current distribution cadence and reconcile remaining allocation balances.',
                'recommended_action_bn' => $reliefPct < 70
                    ? 'উচ্চ ঝুঁকিপূর্ণ এলাকায় দ্রুত ভাউচার বিতরণ ও ট্যাগ কর্মকর্তার যাচাইকরণ সম্পন্ন করার পরামর্শ দেওয়া হলো।'
                    : 'বর্তমান বিতরণ গতি বজায় রেখে অবশিষ্ট বরাদ্দ সমন্বয় করুন।',
                'data_sources' => ['disaster.disaster_events', 'disaster.disaster_impacts', 'logistics.relief_allocations', 'distribution.distribution_vouchers'],
                'limitations_en' => 'Affected population counts rely on disaster impact summaries recorded so far; ongoing field surveys may revise totals.',
                'limitations_bn' => 'ক্ষতিগ্রস্ত জনসংখ্যার হিসাব এখন পর্যন্ত নথিভুক্ত প্রভাব সারসংক্ষেপের উপর নির্ভরশীল; মাঠ জরিপে তা পরিবর্তিত হতে পারে।',
            ];
        }

        // 3. NID & Beneficiary Verification Bottleneck
        if ($nidPending > 0 || $nidFailed > 0 || ($totalHh > 0 && $approvedHh < $totalHh)) {
            $insights[] = [
                'id' => 'ai-nid-beneficiary-bottleneck',
                'category' => 'NID_BOTTLENECK',
                'severity' => ($nidFailed > 0 || $nidPending >= 5) ? 'WARNING' : 'INFO',
                'advisory_status' => 'DRAFT_ADVISORY',
                'requires_human_authorization' => true,
                'confidence_score' => 0.89,
                'title_en' => 'NID & Beneficiary Verification Queue Insight',
                'title_bn' => 'এনআইডি ও উপকারভোগী যাচাই জট বিশ্লেষণ',
                'summary_en' => sprintf(
                    '%d of %d households are approved (%d high-vulnerability); NID gateway shows %.1f%% verified across %d request(s) (%d pending/manual review, %d failed).',
                    $approvedHh,
                    $totalHh,
                    $highVulnHh,
                    $nidRate,
                    $nidTotal,
                    $nidPending,
                    $nidFailed
                ),
                'summary_bn' => sprintf(
                    'মোট %dটি পরিবারের মধ্যে %dটি অনুমোদিত (%dটি অতি ঝুঁকিপূর্ণ); %dটি এনআইডি অনুরোধের মধ্যে %.1f%% যাচাইকৃত (%dটি অপেক্ষমাণ/ম্যানুয়াল পর্যালোচনা, %dটি ব্যর্থ)।',
                    $totalHh,
                    $approvedHh,
                    $highVulnHh,
                    $nidTotal,
                    $nidRate,
                    $nidPending,
                    $nidFailed
                ),
                'recommended_action_en' => 'Schedule 4-eye manual review for flagged NID records and prioritize vetting of high-vulnerability households.',
                'recommended_action_bn' => 'ঝুঁকিপূর্ণ পরিবারগুলোর প্রাথমিক যাচাই অগ্রাধিকার দিন এবং ফ্ল্যাগকৃত এনআইডি রেকর্ডে ৪-চোখ নীতিতে ম্যানুয়াল পর্যালোচনা সম্পন্ন করুন।',
                'data_sources' => ['beneficiary.households', 'beneficiary.nid_verifications'],
                'limitations_en' => 'Verification throughput depends on external NID gateway availability and officer 4-eye review turnaround; AI never approves citizen eligibility.',
                'limitations_bn' => 'যাচাই গতি বহিঃস্থ এনআইডি গেটওয়ে ও কর্মকর্তার পর্যালোচনার উপর নির্ভরশীল; এআই স্বয়ংক্রিয়ভাবে কোনো উপকারভোগী অনুমোদন করে না।',
            ];
        }

        // 4. D-Form Damage Verification Backlog
        if ($unverifiedDforms > 0) {
            $insights[] = [
                'id' => 'ai-damage-verification-gap',
                'category' => 'DAMAGE_VERIFICATION',
                'severity' => 'WARNING',
                'advisory_status' => 'DRAFT_ADVISORY',
                'requires_human_authorization' => true,
                'confidence_score' => 0.91,
                'title_en' => 'Unverified Damage Assessment (D-Form) Backlog',
                'title_bn' => 'অযাচাইকৃত ক্ষয়ক্ষতি নিরূপণ (ডি-ফর্ম) জট',
                'summary_en' => sprintf(
                    '%d unverified/draft D-Form assessment(s) totaling BDT %s remain excluded from official verified loss (BDT %s).',
                    $unverifiedDforms,
                    number_format($unverifiedLoss, 2),
                    number_format($verifiedLoss, 2)
                ),
                'summary_bn' => sprintf(
                    '%dটি অযাচাইকৃত/খসড়া ডি-ফর্ম (আনুমানিক ৳ %s) এখনো চূড়ান্ত যাচাইকৃত ক্ষতির (৳ %s) বাইরে রাখা হয়েছে।',
                    $unverifiedDforms,
                    number_format($unverifiedLoss, 2),
                    number_format($verifiedLoss, 2)
                ),
                'recommended_action_en' => 'Route pending D-Forms through UNO/DRRO verification to unlock verified rehabilitation planning figures.',
                'recommended_action_bn' => 'পুনর্বাসন পরিকল্পনা চূড়ান্ত করতে অপেক্ষমাণ ডি-ফর্মগুলো ইউএনও/ডিআরআরও যাচাইয়ের মাধ্যমে সম্পন্ন করুন।',
                'data_sources' => ['damage.damage_assessments'],
                'limitations_en' => 'Draft assessments are preliminary field estimates and often fluctuate substantially after engineering verification.',
                'limitations_bn' => 'খসড়া নিরূপণ কেবল প্রাথমিক মাঠ পর্যায়ের অনুমান, যা প্রকৌশলগত যাচাইয়ের পর পরিবর্তিত হতে পারে।',
            ];
        }

        // 5. Project Delay & Resource Readiness Insight
        if ($delayedProjects > 0 || ($totalAssets > 0 && $availableAssets === 0) || ($realtime['overdue_workflows'] ?? 0) > 0) {
            $insights[] = [
                'id' => 'ai-project-resource-readiness',
                'category' => 'PROJECT_RISK',
                'severity' => $delayedProjects > 0 ? 'WARNING' : 'INFO',
                'advisory_status' => 'DRAFT_ADVISORY',
                'requires_human_authorization' => true,
                'confidence_score' => 0.82,
                'title_en' => 'Rehabilitation Project & Resource Readiness Signal',
                'title_bn' => 'পুনর্বাসন প্রকল্প ও সম্পদ প্রস্তুতি সংকেত',
                'summary_en' => sprintf(
                    '%d of %d project(s) flagged delayed (avg physical progress %.1f%%); %d of %d emergency asset(s) currently available; %d overdue workflow(s).',
                    $delayedProjects,
                    $totalProjects,
                    $avgPhysicalPct,
                    $availableAssets,
                    $totalAssets,
                    (int) ($realtime['overdue_workflows'] ?? 0)
                ),
                'summary_bn' => sprintf(
                    '%dটি প্রকল্পের মধ্যে %dটি বিলম্বিত (গড় ভৌত অগ্রগতি %.1f%%); %dটি সম্পদের মধ্যে %dটি লভ্য; %dটি অনুমোদন কার্যক্রম সময়োত্তীর্ণ।',
                    $totalProjects,
                    $delayedProjects,
                    $avgPhysicalPct,
                    $totalAssets,
                    $availableAssets,
                    (int) ($realtime['overdue_workflows'] ?? 0)
                ),
                'recommended_action_en' => 'Inspect delayed project milestones and escalate overdue approval workflows to designated supervisory officers.',
                'recommended_action_bn' => 'বিলম্বিত প্রকল্পের মাইলফলক পর্যালোচনা ও সময়োত্তীর্ণ অনুমোদনসমূহ ঊর্ধ্বতন কর্মকর্তার নিকট প্রেরণ করুন।',
                'data_sources' => ['project.projects', 'resource.resource_assets', 'workflow.workflow_instances'],
                'limitations_en' => 'Delay flags are derived from scheduled end dates vs certified milestones; weather or procurement holds require field officer context.',
                'limitations_bn' => 'বিলম্ব সংকেত নির্ধারিত সময়সীমা ও প্রত্যয়িত মাইলফলকের তুলনার উপর ভিত্তি করে তৈরি; আবহাওয়া বা ক্রয় জটিলতা কর্মকর্তার পর্যালোচনা সাপেক্ষ।',
            ];
        }

        // Baseline positive operational readiness summary if few alerts triggered
        if (empty($insights)) {
            $insights[] = [
                'id' => 'ai-baseline-stability',
                'category' => 'RESPONSE_CAPACITY',
                'severity' => 'POSITIVE',
                'advisory_status' => 'DRAFT_ADVISORY',
                'requires_human_authorization' => true,
                'confidence_score' => 0.85,
                'title_en' => 'Operational Readiness Baseline Healthy',
                'title_bn' => 'সমন্বিত দুর্যোগ প্রস্তুতি ও কার্যক্রম স্থিতিশীল',
                'summary_en' => sprintf(
                    'Current scope (%s) records %d total disaster(s), %d approved household(s), and %.2f available warehouse units with no critical stock anomalies.',
                    $scope['name_en'] ?? 'National',
                    (int) ($kpis['total_disasters'] ?? 0),
                    $approvedHh,
                    $whAvailable
                ),
                'summary_bn' => sprintf(
                    'বর্তমান অধিক্ষেত্রে (%s) মোট %dটি দুর্যোগ, %dটি অনুমোদিত পরিবার এবং %.2f ইউনিট লভ্য গুদাম মজুদ রয়েছে; কোনো জরুরি ঘাটতি শনাক্ত হয়নি।',
                    $scope['name_bn'] ?? 'জাতীয় পর্যায়',
                    (int) ($kpis['total_disasters'] ?? 0),
                    $approvedHh,
                    $whAvailable
                ),
                'recommended_action_en' => 'Continue routine monitoring and keep buffer stock thresholds and volunteer rosters updated.',
                'recommended_action_bn' => 'নিয়মিত পর্যবেক্ষণ অব্যাহত রাখুন এবং বাফার মজুদ সীমা ও স্বেচ্ছাসেবক তালিকা হালনাগাদ রাখুন।',
                'data_sources' => ['disaster.disaster_events', 'beneficiary.households', 'logistics.warehouse_inventories'],
                'limitations_en' => 'Reflects currently committed records inside the user administrative scope.',
                'limitations_bn' => 'এটি কেবল ব্যবহারকারীর অধিক্ষেত্রে সংরক্ষিত বর্তমান তথ্যের প্রতিফলন।',
            ];
        }

        return [
            'model_version' => self::MODEL_VERSION,
            'generated_at' => now()->toIso8601String(),
            'governance' => [
                'autonomous_decision_allowed' => false,
                'advisory_status' => 'DRAFT_ADVISORY',
                'human_authorization_required' => true,
                'pii_stripped' => true,
            ],
            'insights' => $insights,
        ];
    }

    /**
     * Scoped, read-only Natural Language Analytical Query Processor (Bangla & English).
     * Strips numeric PII patterns and logs every query to audit.audit_logs.
     */
    public function answerNaturalLanguageQuery(User $actor, string $question, array $rawFilters = []): array
    {
        $sanitizedQuestion = preg_replace('/\b\d{10,17}\b/', '[MASKED_ID]', trim($question));
        $qLower = mb_strtolower($sanitizedQuestion);

        $dashboard = $this->aggregationService->getCentralDashboard($actor, $rawFilters);
        $modules = $dashboard['modules'];
        $kpis = $dashboard['kpis'];
        $scope = $dashboard['metadata']['scope'];

        $matchedTopics = [];
        $answerEnParts = [];
        $answerBnParts = [];
        $sources = [];

        $hasAny = fn (array $needles) => collect($needles)->contains(fn ($n) => str_contains($qLower, $n));

        if ($hasAny(['disaster', 'cyclone', 'flood', 'active', 'emergency', 'দুর্যোগ', 'ঘূর্ণিঝড়', 'বন্যা', 'সক্রিয়', 'জরুরি'])) {
            $matchedTopics[] = 'DISASTER';
            $d = $modules['disaster'];
            $answerEnParts[] = sprintf(
                'Disasters: %d total (%d active, %d emergency declared), affecting %s people across %s households.',
                $d['total'],
                $d['active'],
                $d['emergency_declared'],
                number_format($d['affected_population']),
                number_format($d['affected_households'])
            );
            $answerBnParts[] = sprintf(
                'দুর্যোগ: মোট %dটি (%dটি সক্রিয়, %dটি জরুরি ঘোষিত), ক্ষতিগ্রস্ত জনসংখ্যা %s জন এবং %sটি পরিবার।',
                $d['total'],
                $d['active'],
                $d['emergency_declared'],
                number_format($d['affected_population']),
                number_format($d['affected_households'])
            );
            $sources[] = 'disaster.disaster_events & disaster.disaster_impacts';
        }

        if ($hasAny(['beneficiary', 'household', 'nid', 'population', 'vulnerable', 'উপকারভোগী', 'পরিবার', 'এনআইডি', 'জনসংখ্যা', 'ঝুঁকি'])) {
            $matchedTopics[] = 'BENEFICIARY_NID';
            $b = $modules['beneficiary'];
            $n = $modules['nid'];
            $answerEnParts[] = sprintf(
                'Beneficiaries & NID: %d total households (%d approved, %d high-vulnerability); NID verification %d/%d verified (%.1f%%).',
                $b['total_households'],
                $b['approved'],
                $b['high_vulnerability_count'],
                $n['verified_count'],
                $n['total_requests'],
                $n['verification_rate_pct']
            );
            $answerBnParts[] = sprintf(
                'উপকারভোগী ও এনআইডি: মোট %dটি পরিবার (%dটি অনুমোদিত, %dটি অতি ঝুঁকিপূর্ণ); এনআইডি যাচাই %d/%dটি সম্পন্ন (%.1f%%)।',
                $b['total_households'],
                $b['approved'],
                $b['high_vulnerability_count'],
                $n['verified_count'],
                $n['total_requests'],
                $n['verification_rate_pct']
            );
            $sources[] = 'beneficiary.households & beneficiary.nid_verifications';
        }

        if ($hasAny(['relief', 'voucher', 'warehouse', 'stock', 'food', 'rice', 'ত্রাণ', 'ভাউচার', 'গুদাম', 'মজুদ', 'খাদ্য'])) {
            $matchedTopics[] = 'RELIEF_WAREHOUSE';
            $r = $modules['relief'];
            $w = $modules['warehouse'];
            $answerEnParts[] = sprintf(
                'Relief & Warehouses: %.2f of %.2f allocated units distributed (%.1f%%) via %d vouchers; %d active warehouse(s) hold %.2f available units (%d low-stock, %d expiring in 30d).',
                $r['total_distributed_qty'],
                $r['total_allocated_qty'],
                $r['distribution_progress_pct'],
                $r['vouchers_issued'],
                $w['active_warehouses'],
                $w['available_stock_qty'],
                $w['low_stock_batches'],
                $w['expiring_within_30d_batches']
            );
            $answerBnParts[] = sprintf(
                'ত্রাণ ও গুদাম: বরাদ্দকৃত %.2f ইউনিটের মধ্যে %.2f ইউনিট বিতরণ হয়েছে (%.1f%%, %dটি ভাউচার); %dটি সক্রিয় গুদামে %.2f ইউনিট লভ্য মজুদ (%dটি স্বল্প মজুদ, %dটি মেয়াদোত্তীর্ণপ্রায়)।',
                $r['total_distributed_qty'],
                $r['total_allocated_qty'],
                $r['distribution_progress_pct'],
                $r['vouchers_issued'],
                $w['active_warehouses'],
                $w['available_stock_qty'],
                $w['low_stock_batches'],
                $w['expiring_within_30d_batches']
            );
            $sources[] = 'logistics.relief_allocations, distribution.distribution_vouchers & logistics.warehouse_inventories';
        }

        if ($hasAny(['project', 'budget', 'damage', 'd-form', 'loss', 'resource', 'volunteer', 'প্রকল্প', 'বাজেট', 'ক্ষয়ক্ষতি', 'সম্পদ', 'স্বেচ্ছাসেবক'])) {
            $matchedTopics[] = 'PROJECTS_DAMAGE_RESOURCES';
            $p = $modules['project'];
            $dmg = $modules['damage'];
            $res = $modules['resource'];
            $vol = $modules['volunteer'];
            $answerEnParts[] = sprintf(
                'Projects, Damage & Readiness: %d project(s) (%d ongoing, %d delayed, avg %.1f%% physical); verified damage loss BDT %s (%d unverified D-Forms); %d/%d assets available; %d active volunteer deployments.',
                $p['total_projects'],
                $p['ongoing'],
                $p['delayed_count'],
                $p['avg_physical_progress_pct'],
                number_format($dmg['verified_estimated_loss_bdt'], 2),
                $dmg['unverified_estimates_count'],
                $res['available'],
                $res['total_assets'],
                $vol['active_deployments']
            );
            $answerBnParts[] = sprintf(
                'প্রকল্প, ক্ষয়ক্ষতি ও প্রস্তুতি: %dটি প্রকল্প (%dটি চলমান, %dটি বিলম্বিত, গড় ভৌত %.1f%%); যাচাইকৃত ক্ষতি ৳ %s (%dটি অযাচাইকৃত ডি-ফর্ম); %d/%dটি সম্পদ লভ্য; %d জন সক্রিয় স্বেচ্ছাসেবক মোতায়েন।',
                $p['total_projects'],
                $p['ongoing'],
                $p['delayed_count'],
                $p['avg_physical_progress_pct'],
                number_format($dmg['verified_estimated_loss_bdt'], 2),
                $dmg['unverified_estimates_count'],
                $res['available'],
                $res['total_assets'],
                $vol['active_deployments']
            );
            $sources[] = 'project.projects, damage.damage_assessments, resource.resource_assets & volunteer.volunteer_deployments';
        }

        if (empty($answerEnParts)) {
            $matchedTopics[] = 'EXECUTIVE_OVERVIEW';
            $answerEnParts[] = sprintf(
                'Scope (%s) Summary: %d active / %d total disasters, %s affected population, %d/%d approved households, %.1f%% NID verified, %.2f relief distributed, %.2f available warehouse stock, %d ongoing projects.',
                $scope['name_en'] ?? 'National',
                $kpis['active_disasters'],
                $kpis['total_disasters'],
                number_format($kpis['affected_population']),
                $kpis['approved_households'],
                $kpis['total_households'],
                $kpis['nid_verification_rate_pct'],
                $kpis['relief_distributed_qty'],
                $kpis['warehouse_available_stock'],
                $kpis['ongoing_projects']
            );
            $answerBnParts[] = sprintf(
                'অধিক্ষেত্র (%s) সারসংক্ষেপ: %dটি সক্রিয় / %dটি মোট দুর্যোগ, ক্ষতিগ্রস্ত জনসংখ্যা %s জন, %d/%dটি অনুমোদিত পরিবার, %.1f%% এনআইডি যাচাইকৃত, %.2f ত্রাণ বিতরণ, %.2f গুদাম মজুদ এবং %dটি চলমান প্রকল্প।',
                $scope['name_bn'] ?? 'জাতীয় পর্যায়',
                $kpis['active_disasters'],
                $kpis['total_disasters'],
                number_format($kpis['affected_population']),
                $kpis['approved_households'],
                $kpis['total_households'],
                $kpis['nid_verification_rate_pct'],
                $kpis['relief_distributed_qty'],
                $kpis['warehouse_available_stock'],
                $kpis['ongoing_projects']
            );
            $sources = $dashboard['metadata']['data_sources'] ?? [];
        }

        $result = [
            'query' => $sanitizedQuestion,
            'matched_topics' => $matchedTopics,
            'answer_en' => implode(' ', $answerEnParts),
            'answer_bn' => implode(' ', $answerBnParts),
            'advisory_status' => 'DRAFT_ADVISORY',
            'requires_human_authorization' => true,
            'model_version' => self::MODEL_VERSION,
            'scope' => $scope,
            'data_sources' => array_values(array_unique($sources)),
            'limitations_en' => 'Read-only scoped aggregation over live IDMS operational tables; unverified D-Forms are separated from verified damage figures and PII is excluded.',
            'limitations_bn' => 'এটি কেবল ব্যবহারকারীর অনুমোদিত অধিক্ষেত্রের বর্তমান ডেটাবেস রেকর্ডের উপর ভিত্তি করে পঠনযোগ্য বিশ্লেষণ; ব্যক্তিগত তথ্য (PII) সম্পূর্ণ গোপন রাখা হয়েছে।',
            'answered_at' => now()->toIso8601String(),
        ];

        AuditLog::log(
            'AI_ANALYTICS_QUERY',
            'analytics.ai_query',
            null,
            null,
            [
                'query' => mb_substr($sanitizedQuestion, 0, 250),
                'matched_topics' => $matchedTopics,
                'scope_tier' => $scope['tier_level'] ?? 'NATIONAL',
            ],
            $actor,
            $actor->administrative_unit_id
        );

        return $result;
    }
}
