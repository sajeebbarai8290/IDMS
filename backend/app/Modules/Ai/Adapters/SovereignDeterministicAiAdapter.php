<?php

namespace App\Modules\Ai\Adapters;

use App\Modules\Ai\Contracts\AiProviderInterface;

/**
 * Sovereign on-premise deterministic analytical & bilingual NLP adapter.
 * Executes completely inside the IDMS perimeter with zero external network calls or data sharing.
 */
class SovereignDeterministicAiAdapter implements AiProviderInterface
{
    public function getProviderName(): string
    {
        return 'sovereign_local';
    }

    public function getModelName(): string
    {
        return (string) config('services.ai.model_name', 'idms-sovereign-advisory-v2');
    }

    public function getModelVersion(): string
    {
        return (string) config('services.ai.model_version', '2.0.0');
    }

    public function isExternal(): bool
    {
        return false;
    }

    public function healthCheck(): array
    {
        return [
            'provider' => $this->getProviderName(),
            'model_name' => $this->getModelName(),
            'model_version' => $this->getModelVersion(),
            'is_external' => false,
            'status' => 'HEALTHY',
            'residency' => 'BD_SOVEREIGN_ON_PREMISE',
        ];
    }

    public function synthesizeNarrative(array $sanitizedContext, string $reportType, string $language): array
    {
        $scopeNameEn = $sanitizedContext['scope']['name_en'] ?? 'National';
        $scopeNameBn = $sanitizedContext['scope']['name_bn'] ?? 'জাতীয় পর্যায়';
        $kpis = $sanitizedContext['kpis'] ?? [];
        $modules = $sanitizedContext['modules'] ?? [];
        $predictions = $sanitizedContext['predictions'] ?? [];

        $activeDisasters = (int) ($kpis['active_disasters'] ?? 0);
        $affectedPop = (int) ($kpis['affected_population'] ?? 0);
        $approvedHh = (int) ($kpis['approved_households'] ?? 0);
        $totalHh = (int) ($kpis['total_households'] ?? 0);
        $reliefDistributed = (float) ($kpis['relief_distributed_qty'] ?? 0);
        $reliefPct = (float) ($kpis['relief_distribution_pct'] ?? 0);
        $verifiedLoss = (float) ($kpis['verified_damage_loss_bdt'] ?? 0);
        $unverifiedLoss = (float) ($kpis['unverified_damage_loss_bdt'] ?? 0);
        $whStock = (float) ($kpis['warehouse_available_stock'] ?? 0);
        $ongoingProjects = (int) ($kpis['ongoing_projects'] ?? 0);
        $delayedProjects = (int) ($modules['project']['delayed_count'] ?? 0);

        $observationsEn = [];
        $observationsBn = [];
        $recommendationsEn = [];
        $recommendationsBn = [];

        switch ($reportType) {
            case 'DISASTER_SUMMARY':
                $summaryEn = sprintf(
                    'Advisory Disaster Summary (%s): %d active disaster(s) out of %d total recorded events, impacting an estimated %s people. Verified figures reflect officially reported impacts within authorized scope.',
                    $scopeNameEn,
                    $activeDisasters,
                    (int) ($kpis['total_disasters'] ?? 0),
                    number_format($affectedPop)
                );
                $summaryBn = sprintf(
                    'দুর্যোগ সারসংক্ষেপ (%s): মোট %dটি নথিভুক্ত দুর্যোগের মধ্যে %dটি বর্তমানে সক্রিয়, যাতে আনুমানিক %s জন মানুষ ক্ষতিগ্রস্ত হয়েছেন।',
                    $scopeNameBn,
                    (int) ($kpis['total_disasters'] ?? 0),
                    $activeDisasters,
                    number_format($affectedPop)
                );
                $observationsEn[] = sprintf('Emergency declarations active: %d; active response operations: %d.', (int) ($modules['disaster']['emergency_declared'] ?? 0), (int) ($kpis['active_response_operations'] ?? 0));
                $observationsBn[] = sprintf('সক্রিয় জরুরি ঘোষণা: %dটি; চলমান সাড়াদান কার্যক্রম: %dটি।', (int) ($modules['disaster']['emergency_declared'] ?? 0), (int) ($kpis['active_response_operations'] ?? 0));
                $recommendationsEn[] = 'Prioritize continuous field situation verification and confirm multi-location impact records before finalizing response escalations.';
                $recommendationsBn[] = 'মাঠ পর্যায়ের পরিস্থিতি যাচাই অব্যাহত রাখুন এবং সাড়াদান বৃদ্ধির পূর্বে প্রভাব প্রতিবেদন নিশ্চিত করুন।';
                break;

            case 'BENEFICIARY_STATISTICS':
                $nidRate = (float) ($kpis['nid_verification_rate_pct'] ?? 0);
                $highVuln = (int) ($modules['beneficiary']['high_vulnerability_count'] ?? 0);
                $summaryEn = sprintf(
                    'Advisory Beneficiary Statistics (%s): %d of %d registered households are approved (%d high-vulnerability), with %.1f%% NID verification completion. Individual citizen PII is excluded.',
                    $scopeNameEn,
                    $approvedHh,
                    $totalHh,
                    $highVuln,
                    $nidRate
                );
                $summaryBn = sprintf(
                    'উপকারভোগী পরিসংখ্যান (%s): নিবন্ধিত %dটি পরিবারের মধ্যে %dটি অনুমোদিত (%dটি অতি ঝুঁকিপূর্ণ) এবং এনআইডি যাচাই সম্পন্ন %.1f%%। ব্যক্তিগত তথ্য সম্পূর্ণ গোপন রাখা হয়েছে।',
                    $scopeNameBn,
                    $totalHh,
                    $approvedHh,
                    $highVuln,
                    $nidRate
                );
                $observationsEn[] = sprintf('Pending/manual-review NID checks: %d.', (int) ($modules['nid']['pending_count'] ?? 0) + (int) ($modules['nid']['manual_review_required_count'] ?? 0));
                $observationsBn[] = sprintf('অপেক্ষমাণ/ম্যানুয়াল পর্যালোচনাধীন এনআইডি যাচাই: %dটি।', (int) ($modules['nid']['pending_count'] ?? 0) + (int) ($modules['nid']['manual_review_required_count'] ?? 0));
                $recommendationsEn[] = 'Route pending households through authorized 4-eye UDMC/UNO/PIO vetting; AI never approves or rejects citizen eligibility.';
                $recommendationsBn[] = 'অপেক্ষমাণ পরিবারগুলো ৪-চোখ নীতিতে ইউডিএমসি/ইউএনও/পিআইও যাচাইয়ের মাধ্যমে সম্পন্ন করুন; এআই কখনো স্বয়ংক্রিয়ভাবে যোগ্যতা নির্ধারণ করে না।';
                break;

            case 'RELIEF_DISTRIBUTION':
                $lowStock = (int) ($modules['warehouse']['low_stock_batches'] ?? 0);
                $summaryEn = sprintf(
                    'Advisory Relief Distribution Summary (%s): %.2f units physically distributed (%.1f%% of allocated), supported by %.2f available warehouse stock units (%d low-stock batches flagged).',
                    $scopeNameEn,
                    $reliefDistributed,
                    $reliefPct,
                    $whStock,
                    $lowStock
                );
                $summaryBn = sprintf(
                    'ত্রাণ বিতরণ প্রতিবেদন (%s): মোট %.2f ইউনিট ত্রাণ মাঠ পর্যায়ে বিতরণ হয়েছে (বরাদ্দের %.1f%%); গুদামে %.2f ইউনিট লভ্য মজুদ আছে (%dটি ব্যাচ স্বল্প মজুদে)।',
                    $scopeNameBn,
                    $reliefDistributed,
                    $reliefPct,
                    $whStock,
                    $lowStock
                );
                $observationsEn[] = sprintf('Pending relief requisitions: %d; vouchers awaiting Tag Officer verification: %d.', (int) ($modules['relief']['pending_requisitions'] ?? 0), (int) ($modules['relief']['vouchers_unverified_count'] ?? 0));
                $observationsBn[] = sprintf('অপেক্ষমাণ ত্রাণ চাহিদাপত্র: %dটি; ট্যাগ কর্মকর্তার যাচাই অপেক্ষমাণ ভাউচার: %dটি।', (int) ($modules['relief']['pending_requisitions'] ?? 0), (int) ($modules['relief']['vouchers_unverified_count'] ?? 0));
                $recommendationsEn[] = 'Submit inter-warehouse replenishment requisitions for low-stock godowns for DRRO/DC sign-off.';
                $recommendationsBn[] = 'স্বল্প মজুদের গুদামের জন্য পুনঃসরবরাহ চাহিদাপত্র ডিআরআরও/ডিসি অনুমোদনের জন্য উপস্থাপন করুন।';
                break;

            case 'DAMAGE_ASSESSMENT':
                $unverifiedCount = (int) ($modules['damage']['unverified_estimates_count'] ?? 0);
                $summaryEn = sprintf(
                    'Advisory Damage Assessment Summary (%s): Verified D-Form loss stands at BDT %s, explicitly separated from BDT %s across %d unverified/draft assessment(s).',
                    $scopeNameEn,
                    number_format($verifiedLoss, 2),
                    number_format($unverifiedLoss, 2),
                    $unverifiedCount
                );
                $summaryBn = sprintf(
                    'ক্ষয়ক্ষতি নিরূপণ সারসংক্ষেপ (%s): যাচাইকৃত ডি-ফর্ম অনুযায়ী ক্ষতির পরিমাণ ৳ %s এবং %dটি অযাচাইকৃত খসড়া প্রতিবেদনে আনুমানিক ৳ %s পৃথকভাবে চিহ্নিত আছে।',
                    $scopeNameBn,
                    number_format($verifiedLoss, 2),
                    $unverifiedCount,
                    number_format($unverifiedLoss, 2)
                );
                $observationsEn[] = 'Preliminary unverified D-Forms remain excluded from official rehabilitation budget totals until engineering verification.';
                $observationsBn[] = 'প্রকৌশলগত ও প্রশাসনিক যাচাই সম্পন্ন না হওয়া পর্যন্ত খসড়া ডি-ফর্মের অঙ্ক চূড়ান্ত পুনর্বাসন বাজেটে যুক্ত করা হয় না।';
                $recommendationsEn[] = 'Prioritize technical verification of pending D-Forms in high-loss districts.';
                $recommendationsBn[] = 'উচ্চ ক্ষতির জেলাগুলোতে অপেক্ষমাণ ডি-ফর্মগুলোর কারিগরি যাচাই অগ্রাধিকার দিন।';
                break;

            case 'PROJECT_PROGRESS':
                $avgPct = (float) ($kpis['avg_project_progress_pct'] ?? 0);
                $summaryEn = sprintf(
                    'Advisory Project Progress Summary (%s): %d ongoing project(s) averaging %.1f%% physical progress, with %d project(s) flagged delayed.',
                    $scopeNameEn,
                    $ongoingProjects,
                    $avgPct,
                    $delayedProjects
                );
                $summaryBn = sprintf(
                    'প্রকল্প অগ্রগতি সারসংক্ষেপ (%s): বর্তমানে %dটি প্রকল্প চলমান রয়েছে (গড় ভৌত অগ্রগতি %.1f%%) এবং %dটি প্রকল্প বিলম্বিত হিসেবে চিহ্নিত হয়েছে।',
                    $scopeNameBn,
                    $ongoingProjects,
                    $avgPct,
                    $delayedProjects
                );
                $observationsEn[] = sprintf('High delay-risk projects identified by forecast: %d.', (int) ($predictions['project_delay_risk']['high_risk_count'] ?? $delayedProjects));
                $observationsBn[] = sprintf('পূর্বাভাস অনুযায়ী উচ্চ বিলম্ব ঝুঁকিপূর্ণ প্রকল্প: %dটি।', (int) ($predictions['project_delay_risk']['high_risk_count'] ?? $delayedProjects));
                $recommendationsEn[] = 'Schedule engineering field inspections for projects with schedule-to-progress lag exceeding 15 percentage points.';
                $recommendationsBn[] = 'যেসব প্রকল্পের সময়সীমা ও ভৌত অগ্রগতির ব্যবধান ১৫% এর বেশি, সেগুলোতে প্রকৌশল পরিদর্শন নির্ধারণ করুন।';
                break;

            default: // EXECUTIVE_MANAGEMENT
                $summaryEn = sprintf(
                    'Advisory Executive Management Summary (%s): %d active disaster(s) affecting %s people; %d/%d households approved; %.1f%% relief distributed; BDT %s verified damage loss; %.2f warehouse units available; %d ongoing projects (%d delayed).',
                    $scopeNameEn,
                    $activeDisasters,
                    number_format($affectedPop),
                    $approvedHh,
                    $totalHh,
                    $reliefPct,
                    number_format($verifiedLoss, 2),
                    $whStock,
                    $ongoingProjects,
                    $delayedProjects
                );
                $summaryBn = sprintf(
                    'নির্বাহী ব্যবস্থাপনা সারসংক্ষেপ (%s): %dটি সক্রিয় দুর্যোগে %s জন ক্ষতিগ্রস্ত; %d/%dটি পরিবার অনুমোদিত; %.1f%% ত্রাণ বিতরণ সম্পন্ন; যাচাইকৃত ক্ষতি ৳ %s; গুদামে %.2f ইউনিট মজুদ; %dটি চলমান প্রকল্প (%dটি বিলম্বিত)।',
                    $scopeNameBn,
                    $activeDisasters,
                    number_format($affectedPop),
                    $approvedHh,
                    $totalHh,
                    $reliefPct,
                    number_format($verifiedLoss, 2),
                    $whStock,
                    $ongoingProjects,
                    $delayedProjects
                );
                $observationsEn[] = 'All metrics reflect strictly scoped actual records; predictive demand and stockout horizons are provided separately as advisory estimates.';
                $observationsBn[] = 'সকল সূচক অনুমোদিত অধিক্ষেত্রের প্রকৃত তথ্যের উপর ভিত্তি করে তৈরি এবং পূর্বাভাসসমূহ পৃথক পরামর্শমূলক অনুমান হিসেবে প্রদর্শিত হয়েছে।';
                $recommendationsEn[] = 'Review inventory shortage alerts and pending D-Form verifications prior to authorizing official allocations.';
                $recommendationsBn[] = 'সরকারি বরাদ্দ অনুমোদনের পূর্বে গুদাম ঘাটতি সতর্কতা ও অপেক্ষমাণ ডি-ফর্ম যাচাই পর্যালোচনা করুন।';
                break;
        }

        return [
            'summary_en' => $summaryEn,
            'summary_bn' => $summaryBn,
            'observations_en' => $observationsEn,
            'observations_bn' => $observationsBn,
            'recommendations_en' => $recommendationsEn,
            'recommendations_bn' => $recommendationsBn,
            'confidence_score' => 0.86,
        ];
    }

    public function classifyNaturalLanguageIntent(string $sanitizedQuestion, array $allowedTools): array
    {
        $q = mb_strtolower($sanitizedQuestion);

        // Extract optional disaster type
        $disasterType = null;
        if (str_contains($q, 'flood') || str_contains($q, 'বন্যা')) {
            $disasterType = 'FLOOD';
        } elseif (str_contains($q, 'cyclone') || str_contains($q, 'ঘূর্ণিঝড়')) {
            $disasterType = 'CYCLONE';
        } elseif (str_contains($q, 'riverbank') || str_contains($q, 'erosion') || str_contains($q, 'ভাঙন')) {
            $disasterType = 'RIVERBANK_EROSION';
        } elseif (str_contains($q, 'landslide') || str_contains($q, 'ভূমিধস')) {
            $disasterType = 'LANDSLIDE';
        }

        // Order matters: match specific operational questions cleanly
        if ($this->containsAny($q, ['low stock', 'warehouse', 'godown', 'shortage', 'stockout', 'expir', 'গুদাম', 'মজুদ', 'স্বল্প', 'ঘাটতি'])) {
            return [
                'tool' => 'WAREHOUSE_LOW_STOCK',
                'confidence' => 0.91,
                'params' => [],
            ];
        }

        if ($this->containsAny($q, ['delayed', 'delay', 'project', 'recovery project', 'বিলম্ব', 'প্রকল্প', 'পুনরুদ্ধার'])) {
            return [
                'tool' => 'DELAYED_PROJECTS',
                'confidence' => 0.90,
                'params' => [],
            ];
        }

        if ($this->containsAny($q, ['highest', 'most damage', 'damage', 'd-form', 'loss', 'ক্ষয়ক্ষতি', 'ক্ষতি', 'ডি-ফর্ম', 'সর্বোচ্চ'])) {
            return [
                'tool' => 'HIGHEST_DAMAGE_DISTRICTS',
                'confidence' => 0.90,
                'params' => ['disaster_type' => $disasterType],
            ];
        }

        if ($this->containsAny($q, ['relief', 'distribution', 'voucher', 'progress', 'ত্রাণ', 'বিতরণ', 'ভাউচার', 'অগ্রগতি'])) {
            return [
                'tool' => 'RELIEF_DISTRIBUTION_PROGRESS',
                'confidence' => 0.89,
                'params' => ['disaster_type' => $disasterType],
            ];
        }

        if ($this->containsAny($q, ['beneficiar', 'household', 'affected by', 'how many', 'nid', 'vulnerable', 'উপকারভোগী', 'পরিবার', 'কতজন', 'এনআইডি'])) {
            return [
                'tool' => 'AFFECTED_BENEFICIARIES',
                'confidence' => 0.89,
                'params' => ['disaster_type' => $disasterType],
            ];
        }

        if ($this->containsAny($q, ['active', 'flood', 'cyclone', 'disaster', 'emergency', 'বন্যা', 'ঘূর্ণিঝড়', 'দুর্যোগ', 'সক্রিয়', 'চলমান'])) {
            return [
                'tool' => 'ACTIVE_DISASTERS_BY_TYPE',
                'confidence' => 0.91,
                'params' => ['disaster_type' => $disasterType],
            ];
        }

        return [
            'tool' => in_array('EXECUTIVE_SCOPE_SUMMARY', $allowedTools, true) ? 'EXECUTIVE_SCOPE_SUMMARY' : ($allowedTools[0] ?? 'EXECUTIVE_SCOPE_SUMMARY'),
            'confidence' => 0.72,
            'params' => [],
        ];
    }

    protected function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
