<?php

namespace App\Modules\Reporting\Services;

use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Reporting\Models\SituationReport;
use Illuminate\Support\Str;

/**
 * Automated National & Regional Situation Report (SitRep) Generator & Registry.
 */
class SitrepService
{
    public function __construct(
        protected ReportingScopeAndFilterService $scopeFilter,
        protected ReportingAggregationService $aggregationService
    ) {}

    public function listSitreps(User $actor, array $filters = [])
    {
        $context = $this->scopeFilter->resolveContext($actor, $filters);

        $query = SituationReport::with([
            'disasterEvent:id,disaster_code,name_en,name_bn,severity_level,lifecycle_phase',
            'administrativeUnit:id,code,name_en,name_bn,tier_level',
            'generator:id,full_name_en,full_name_bn,role_code',
        ]);

        $this->scopeFilter->applyAdminUnitScope($query, $context);

        if (!empty($filters['period_type'])) {
            $query->where('period_type', strtoupper((string) $filters['period_type']));
        }
        if (!empty($filters['disaster_event_id'])) {
            $query->where('disaster_event_id', $filters['disaster_event_id']);
        }
        if ($context['is_external_partner']) {
            $query->whereIn('status', [SituationReport::STATUS_PUBLISHED, SituationReport::STATUS_GENERATED]);
        }

        return $query->orderByDesc('report_date')->orderByDesc('generated_at')->paginate(
            max(5, min(100, (int) ($filters['per_page'] ?? 15)))
        );
    }

    public function generateSitrep(User $actor, array $data): SituationReport
    {
        $filters = array_filter([
            'disaster_event_id' => $data['disaster_event_id'] ?? null,
            'administrative_unit_id' => $data['administrative_unit_id'] ?? $actor->administrative_unit_id,
            'organization_id' => $data['organization_id'] ?? null,
        ]);

        $context = $this->scopeFilter->resolveContext($actor, $filters);
        $dashboard = $this->aggregationService->getExecutiveDashboard($actor, $filters);

        $periodType = $data['period_type'] ?? SituationReport::PERIOD_DAILY;
        $reportDate = $data['report_date'] ?? now()->toDateString();
        $disaster = !empty($filters['disaster_event_id']) ? DisasterEvent::find($filters['disaster_event_id']) : null;
        $scopeNameEn = $context['requested_unit']?->name_en ?? ($context['scope_summary']['name_en'] ?? 'National');
        $scopeNameBn = $context['requested_unit']?->name_bn ?? ($context['scope_summary']['name_bn'] ?? 'জাতীয় পর্যায়');

        $titleEn = $data['title_en'] ?? sprintf(
            '%s Situation Report (%s) — %s',
            ucfirst(strtolower($periodType)),
            $scopeNameEn,
            $reportDate
        );
        $titleBn = $data['title_bn'] ?? sprintf(
            '%s পরিস্থিতি প্রতিবেদন (%s) — %s',
            $periodType === 'DAILY' ? 'দৈনিক' : ($periodType === 'WEEKLY' ? 'সাপ্তাহিক' : 'বিশেষ'),
            $scopeNameBn,
            $reportDate
        );

        $m = $dashboard['modules'];
        $execEn = sprintf(
            'As of %s (%s): %d active disasters, %d approved beneficiary households, %.2f relief units distributed (%.1f%% of allocated), BDT %s verified damage loss (%d unverified D-Forms separated), %d active response operations, and %d ongoing projects.',
            $reportDate,
            $scopeNameEn,
            $m['disaster']['active'],
            $m['beneficiary']['approved'],
            $m['relief']['total_distributed_qty'],
            $m['relief']['distribution_progress_pct'],
            number_format((float) $m['damage']['verified_estimated_loss_bdt'], 2),
            $m['damage']['unverified_estimates_count'],
            $m['response']['active_or_ongoing'],
            $m['project']['ongoing']
        );

        $execBn = sprintf(
            '%s তারিখ পর্যন্ত (%s): %dটি সক্রিয় দুর্যোগ, %dটি অনুমোদিত উপকারভোগী পরিবার, %.2f একক ত্রাণ বিতরণ (%.1f%%), %s টাকা যাচাইকৃত ক্ষয়ক্ষতি (%dটি অযাচাইকৃত ডি-ফর্ম পৃথক), %dটি সক্রিয় সাড়াদান অভিযান এবং %dটি চলমান প্রকল্প।',
            $reportDate,
            $scopeNameBn,
            $m['disaster']['active'],
            $m['beneficiary']['approved'],
            $m['relief']['total_distributed_qty'],
            $m['relief']['distribution_progress_pct'],
            number_format((float) $m['damage']['verified_estimated_loss_bdt'], 2),
            $m['damage']['unverified_estimates_count'],
            $m['response']['active_or_ongoing'],
            $m['project']['ongoing']
        );

        $publish = (bool) ($data['publish'] ?? false);

        $sitrep = SituationReport::create([
            'sitrep_no' => 'SITREP-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5)),
            'period_type' => $periodType,
            'report_date' => $reportDate,
            'disaster_event_id' => $disaster?->id,
            'administrative_unit_id' => $context['requested_unit']?->id ?? $actor->administrative_unit_id,
            'organization_id' => $context['organization_id'] ?? $actor->organization_id,
            'title_en' => $titleEn,
            'title_bn' => $titleBn,
            'executive_summary_en' => $execEn,
            'executive_summary_bn' => $execBn,
            'metrics_snapshot' => [
                'kpis' => $dashboard['kpis'],
                'modules' => $dashboard['modules'],
            ],
            'data_sources' => $dashboard['metadata']['data_sources'],
            'completeness_notices' => $dashboard['completeness_notices'],
            'methodology_notes' => $dashboard['metadata']['methodology_notes'],
            'filters' => $dashboard['metadata']['applied_filters'],
            'status' => $publish ? SituationReport::STATUS_PUBLISHED : SituationReport::STATUS_GENERATED,
            'generated_by' => $actor->id,
            'generated_at' => now(),
            'published_by' => $publish ? $actor->id : null,
            'published_at' => $publish ? now() : null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        AuditLog::log(
            'SITUATION_REPORT_GENERATED',
            SituationReport::class,
            $sitrep->id,
            null,
            ['sitrep_no' => $sitrep->sitrep_no, 'period_type' => $sitrep->period_type, 'status' => $sitrep->status],
            $actor,
            $sitrep->administrative_unit_id
        );

        return $sitrep->fresh(['disasterEvent', 'administrativeUnit', 'generator']);
    }
}
