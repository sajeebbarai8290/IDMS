<?php

namespace App\Modules\Reporting\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiary\Models\Household;
use App\Modules\DamageAssessment\Models\DamageAssessment;
use App\Modules\Disaster\Models\DisasterCategory;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\Project\Models\Project;
use App\Modules\Relief\Models\ReliefAllocation;
use App\Modules\Relief\Models\ReliefCategory;
use App\Modules\Relief\Models\ReliefRequisition;
use App\Modules\Reporting\Models\ReportConfiguration;
use App\Modules\Reporting\Services\AiInsightsService;
use App\Modules\Reporting\Services\ReportingAggregationService;
use App\Modules\Reporting\Services\ReportingScopeAndFilterService;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportingDashboardController extends Controller
{
    public function __construct(
        protected ReportingAggregationService $aggregationService,
        protected ReportingScopeAndFilterService $scopeFilter,
        protected AiInsightsService $aiInsightsService
    ) {}

    public function centralDashboard(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        $filters = $this->extractFilters($request);
        $actor = $request->user();
        $payload = $this->aggregationService->getCentralDashboard($actor, $filters);
        $payload['ai_insights'] = $this->aiInsightsService->generateInsights($actor, $payload);

        return response()->json([
            'success' => true,
            'data' => $payload,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function realtime(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        $filters = $this->extractFilters($request);

        return response()->json([
            'success' => true,
            'data' => $this->aggregationService->getRealtimeIndicators($request->user(), $filters),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function aiQuery(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        $validated = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:500'],
            'filters' => ['nullable', 'array'],
        ]);

        $filters = is_array($validated['filters'] ?? null) ? $validated['filters'] : $this->extractFilters($request);

        return response()->json([
            'success' => true,
            'data' => $this->aiInsightsService->answerNaturalLanguageQuery(
                $request->user(),
                $validated['query'],
                $filters
            ),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        $filters = $this->extractFilters($request);

        return response()->json([
            'success' => true,
            'data' => $this->aggregationService->getExecutiveDashboard($request->user(), $filters),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function geographical(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        $filters = $this->extractFilters($request);
        $filters['tier_level'] = $request->query('tier_level', 'DISTRICT');

        return response()->json([
            'success' => true,
            'data' => $this->aggregationService->getGeographicalAnalytics($request->user(), $filters),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function timeSeries(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        $filters = $this->extractFilters($request);
        $filters['time_granularity'] = $request->query('time_granularity', 'MONTHLY');

        return response()->json([
            'success' => true,
            'data' => $this->aggregationService->getTimeBasedAnalytics($request->user(), $filters),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function lookups(Request $request): JsonResponse
    {
        Gate::authorize('viewAnalytics', ReportConfiguration::class);

        $actor = $request->user();
        $context = $this->scopeFilter->resolveContext($actor, []);

        $units = $this->scopeFilter->getScopedUnits($context);
        $disasterCategories = DisasterCategory::where('is_active', true)->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn']);

        $disastersQuery = DisasterEvent::query()->orderByDesc('declaration_date');
        $this->scopeFilter->applyDisasterScope($disastersQuery, $context);
        $disasters = $disastersQuery->limit(100)->get(['id', 'disaster_code', 'name_en', 'name_bn', 'disaster_type', 'severity_level', 'lifecycle_phase']);

        $orgsQuery = Organization::where('is_active', true)->orderBy('name_en');
        if (!$context['is_national']) {
            $unitIds = $units->pluck('id')->all();
            $orgsQuery->where(function ($q) use ($unitIds, $actor) {
                $q->whereIn('administrative_unit_id', $unitIds);
                if ($actor->organization_id) {
                    $q->orWhere('id', $actor->organization_id);
                }
            });
        }
        $organizations = $orgsQuery->get(['id', 'org_code', 'name_en', 'name_bn', 'org_type', 'tier_level', 'administrative_unit_id']);

        $projectsQuery = $this->aggregationService->scopedProjectsQuery($context);
        $projects = $projectsQuery->orderBy('project_code')->limit(100)->get(['id', 'project_code', 'title_en', 'title_bn', 'status']);

        $reliefCategories = ReliefCategory::where('is_active', true)->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn']);

        return response()->json([
            'success' => true,
            'data' => [
                'administrative_units' => $units,
                'disaster_categories' => $disasterCategories,
                'disasters' => $disasters,
                'organizations' => $organizations,
                'projects' => $projects,
                'relief_categories' => $reliefCategories,
                'beneficiary_categories' => [
                    ['code' => 'EXTREME_POOR', 'name_en' => 'Extreme Poor', 'name_bn' => 'অতি দরিদ্র'],
                    ['code' => 'POOR', 'name_en' => 'Poor', 'name_bn' => 'দরিদ্র'],
                    ['code' => 'HIGH_VULNERABILITY', 'name_en' => 'High Vulnerability (Score >= 60)', 'name_bn' => 'উচ্চ ঝুঁকিপূর্ণ (>= ৬০)'],
                    ['code' => 'FEMALE_HEADED', 'name_en' => 'Female-Headed Households', 'name_bn' => 'নারী-প্রধান পরিবার'],
                    ['code' => 'DISABLED', 'name_en' => 'Persons with Disabilities', 'name_bn' => 'প্রতিবন্ধী সদস্যযুক্ত'],
                    ['code' => 'ELDERLY', 'name_en' => 'Elderly Members', 'name_bn' => 'বয়স্ক সদস্যযুক্ত'],
                    ['code' => 'DISPLACED', 'name_en' => 'Displaced Households', 'name_bn' => 'বাস্তুচ্যুত পরিবার'],
                ],
                'assessment_statuses' => DamageAssessment::VERIFICATION_STATUSES,
                'beneficiary_statuses' => ['DRAFT', 'PENDING_VERIFICATION', 'FIELD_VERIFIED', 'APPROVED', 'REJECTED'],
                'relief_statuses' => array_values(array_unique(array_merge(
                    ReliefRequisition::STATUSES,
                    ReliefAllocation::STATUSES
                ))),
                'project_statuses' => Project::LIFECYCLE_STATUSES,
                'report_types' => ReportConfiguration::REPORT_TYPES,
                'time_granularities' => ReportConfiguration::TIME_GRANULARITIES,
                'export_formats' => ['PDF', 'XLSX', 'CSV', 'DOCX'],
            ],
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    protected function extractFilters(Request $request): array
    {
        return $request->only([
            'administrative_unit_id',
            'division_id',
            'district_id',
            'upazila_id',
            'union_id',
            'organization_id',
            'organization_name',
            'disaster_event_id',
            'disaster_category',
            'beneficiary_category',
            'beneficiary_status',
            'project_id',
            'project_status',
            'relief_category_id',
            'relief_status',
            'assessment_status',
            'time_granularity',
            'date_from',
            'date_to',
            'include_unverified',
            'tier_level',
        ]);
    }
}
