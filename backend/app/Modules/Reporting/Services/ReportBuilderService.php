<?php

namespace App\Modules\Reporting\Services;

use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\DamageAssessment\Models\DamageAssessment;
use App\Modules\Reporting\Models\ReportConfiguration;
use App\Modules\Resource\Models\ResourceAsset;
use App\Modules\Warehouse\Models\Warehouse;
use App\Modules\Warehouse\Models\WarehouseInventory;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Dynamic Report Builder & Reusable Configuration Engine for Module 15.
 */
class ReportBuilderService
{
    public function __construct(
        protected ReportingScopeAndFilterService $scopeFilter,
        protected ReportingAggregationService $aggregationService
    ) {}

    /**
     * Catalog of supported report types and selectable columns (strictly excluding raw PII).
     */
    public function getSchemaCatalog(User $actor): array
    {
        $isPartner = $actor->hasRole('ROLE_EXTERNAL_PARTNER') && !$actor->isNationalScope();

        $catalog = [
            ReportConfiguration::REPORT_TYPE_EXECUTIVE_SUMMARY => [
                'label_en' => 'Executive Cross-Module Summary',
                'label_bn' => 'নির্বাহী সমন্বিত সারসংক্ষেপ',
                'columns' => [
                    ['key' => 'module', 'label_en' => 'Module', 'label_bn' => 'মডিউল'],
                    ['key' => 'total_records', 'label_en' => 'Total Records', 'label_bn' => 'মোট রেকর্ড'],
                    ['key' => 'verified_records', 'label_en' => 'Verified / Approved', 'label_bn' => 'যাচাইকৃত / অনুমোদিত'],
                    ['key' => 'unverified_or_pending', 'label_en' => 'Pending / Unverified', 'label_bn' => 'অপেক্ষমাণ / অযাচাইকৃত'],
                    ['key' => 'completeness_pct', 'label_en' => 'Verification %', 'label_bn' => 'যাচাই শতকরা হার'],
                    ['key' => 'primary_metric', 'label_en' => 'Key Figure', 'label_bn' => 'প্রধান পরিসংখ্যান'],
                ],
            ],
            ReportConfiguration::REPORT_TYPE_GEOGRAPHICAL_COVERAGE => [
                'label_en' => 'Geographical Coverage & Impact',
                'label_bn' => 'ভৌগোলিক কভারেজ ও প্রভাব',
                'columns' => [
                    ['key' => 'code', 'label_en' => 'BBS GeoCode', 'label_bn' => 'জিও কোড'],
                    ['key' => 'name_en', 'label_en' => 'Unit Name (EN)', 'label_bn' => 'এলাকা (ইংরেজি)'],
                    ['key' => 'name_bn', 'label_en' => 'Unit Name (BN)', 'label_bn' => 'এলাকা (বাংলা)'],
                    ['key' => 'tier_level', 'label_en' => 'Tier', 'label_bn' => 'প্রশাসনিক স্তর'],
                    ['key' => 'disasters_count', 'label_en' => 'Disasters', 'label_bn' => 'দুর্যোগ'],
                    ['key' => 'households_total', 'label_en' => 'Households', 'label_bn' => 'পরিবার'],
                    ['key' => 'households_approved', 'label_en' => 'Approved HH', 'label_bn' => 'অনুমোদিত পরিবার'],
                    ['key' => 'vulnerable_households', 'label_en' => 'Vulnerable HH', 'label_bn' => 'ঝুঁকিপূর্ণ পরিবার'],
                    ['key' => 'relief_qty_allocated', 'label_en' => 'Relief Allocated', 'label_bn' => 'বরাদ্দকৃত ত্রাণ'],
                    ['key' => 'relief_qty_distributed', 'label_en' => 'Relief Distributed', 'label_bn' => 'বিতরণকৃত ত্রাণ'],
                    ['key' => 'relief_coverage_pct', 'label_en' => 'Coverage %', 'label_bn' => 'কভারেজ %'],
                    ['key' => 'verified_damage_loss_bdt', 'label_en' => 'Verified Loss (BDT)', 'label_bn' => 'যাচাইকৃত ক্ষতি (টাকা)'],
                ],
            ],
            ReportConfiguration::REPORT_TYPE_DISASTER_IMPACT => [
                'label_en' => 'Disaster Events & Impact',
                'label_bn' => 'দুর্যোগ ও প্রভাব',
                'columns' => [
                    ['key' => 'disaster_code', 'label_en' => 'Disaster Code', 'label_bn' => 'দুর্যোগ কোড'],
                    ['key' => 'name_en', 'label_en' => 'Disaster Name', 'label_bn' => 'দুর্যোগের নাম'],
                    ['key' => 'disaster_type', 'label_en' => 'Category', 'label_bn' => 'ধরন'],
                    ['key' => 'severity_level', 'label_en' => 'Severity', 'label_bn' => 'তীব্রতা'],
                    ['key' => 'lifecycle_phase', 'label_en' => 'Phase', 'label_bn' => 'পর্যায়'],
                    ['key' => 'declaration_date', 'label_en' => 'Declared Date', 'label_bn' => 'ঘোষণার তারিখ'],
                    ['key' => 'affected_population', 'label_en' => 'Affected Population', 'label_bn' => 'ক্ষতিগ্রস্ত জনসংখ্যা'],
                    ['key' => 'affected_households', 'label_en' => 'Affected Households', 'label_bn' => 'ক্ষতিগ্রস্ত পরিবার'],
                    ['key' => 'total_economic_loss_bdt', 'label_en' => 'Economic Loss (BDT)', 'label_bn' => 'আর্থিক ক্ষতি (টাকা)'],
                ],
            ],
            ReportConfiguration::REPORT_TYPE_BENEFICIARY_VULNERABILITY => [
                'label_en' => 'Beneficiary Vulnerability Registry',
                'label_bn' => 'উপকারভোগী ঝুঁকি বিশ্লেষণ',
                'columns' => array_values(array_filter([
                    $isPartner ? null : ['key' => 'household_code', 'label_en' => 'Household Code', 'label_bn' => 'পরিবার কোড'],
                    $isPartner ? null : ['key' => 'hoh_name_en', 'label_en' => 'Head of Household', 'label_bn' => 'পরিবার প্রধান'],
                    ['key' => 'unit_name', 'label_en' => 'Administrative Unit', 'label_bn' => 'প্রশাসনিক এলাকা'],
                    ['key' => 'income_category', 'label_en' => 'Income Category', 'label_bn' => 'আয় শ্রেণি'],
                    ['key' => 'family_member_count', 'label_en' => 'Family Members', 'label_bn' => 'সদস্য সংখ্যা'],
                    ['key' => 'vulnerability_score', 'label_en' => 'Vulnerability Score', 'label_bn' => 'ঝুঁকি স্কোর'],
                    ['key' => 'verification_status', 'label_en' => 'Status', 'label_bn' => 'অবস্থা'],
                    ['key' => 'nid_verified', 'label_en' => 'NID Verified', 'label_bn' => 'এনআইডি যাচাইকৃত'],
                ])),
            ],
            ReportConfiguration::REPORT_TYPE_RELIEF_DISTRIBUTION => [
                'label_en' => 'Relief Allocation & Distribution',
                'label_bn' => 'ত্রাণ বরাদ্দ ও বিতরণ',
                'columns' => [
                    ['key' => 'allocation_order_no', 'label_en' => 'Allocation No', 'label_bn' => 'বরাদ্দ নম্বর'],
                    ['key' => 'disaster_name', 'label_en' => 'Disaster', 'label_bn' => 'দুর্যোগ'],
                    ['key' => 'unit_name', 'label_en' => 'Jurisdiction', 'label_bn' => 'এলাকা'],
                    ['key' => 'status', 'label_en' => 'Status', 'label_bn' => 'অবস্থা'],
                    ['key' => 'quantity_allocated', 'label_en' => 'Allocated Qty', 'label_bn' => 'বরাদ্দ পরিমাণ'],
                    ['key' => 'quantity_distributed', 'label_en' => 'Distributed Qty', 'label_bn' => 'বিতরণ পরিমাণ'],
                    ['key' => 'distribution_pct', 'label_en' => 'Distribution %', 'label_bn' => 'বিতরণ %'],
                ],
            ],
            ReportConfiguration::REPORT_TYPE_DAMAGE_ASSESSMENT => [
                'label_en' => 'Damage Assessment (D-Form)',
                'label_bn' => 'ক্ষয়ক্ষতি নিরূপণ (ডি-ফর্ম)',
                'columns' => [
                    ['key' => 'd_form_code', 'label_en' => 'D-Form Code', 'label_bn' => 'ডি-ফর্ম কোড'],
                    ['key' => 'disaster_name', 'label_en' => 'Disaster', 'label_bn' => 'দুর্যোগ'],
                    ['key' => 'unit_name', 'label_en' => 'Location', 'label_bn' => 'এলাকা'],
                    ['key' => 'assessing_organization', 'label_en' => 'Organization', 'label_bn' => 'সংস্থা'],
                    ['key' => 'severity_level', 'label_en' => 'Severity', 'label_bn' => 'তীব্রতা'],
                    ['key' => 'verification_status', 'label_en' => 'Verification Status', 'label_bn' => 'যাচাই অবস্থা'],
                    ['key' => 'affected_households', 'label_en' => 'Affected HH', 'label_bn' => 'ক্ষতিগ্রস্ত পরিবার'],
                    ['key' => 'total_fully_damaged', 'label_en' => 'Fully Damaged', 'label_bn' => 'সম্পূর্ণ ক্ষতিগ্রস্ত'],
                    ['key' => 'total_estimated_loss_bdt', 'label_en' => 'Estimated Loss (BDT)', 'label_bn' => 'আনুমানিক ক্ষতি (টাকা)'],
                    ['key' => 'assessment_date', 'label_en' => 'Assessment Date', 'label_bn' => 'নিরূপণের তারিখ'],
                ],
            ],
            ReportConfiguration::REPORT_TYPE_RESOURCE_ASSET => [
                'label_en' => 'Resource & Asset Readiness',
                'label_bn' => 'সম্পদ ও সরঞ্জাম প্রস্তুতি',
                'columns' => [
                    ['key' => 'asset_code', 'label_en' => 'Asset Code', 'label_bn' => 'সম্পদ কোড'],
                    ['key' => 'name_en', 'label_en' => 'Asset Name', 'label_bn' => 'সম্পদের নাম'],
                    ['key' => 'asset_type', 'label_en' => 'Type', 'label_bn' => 'ধরন'],
                    ['key' => 'unit_name', 'label_en' => 'Jurisdiction', 'label_bn' => 'এলাকা'],
                    ['key' => 'owning_organization', 'label_en' => 'Organization', 'label_bn' => 'সংস্থা'],
                    ['key' => 'status', 'label_en' => 'Status', 'label_bn' => 'অবস্থা'],
                    ['key' => 'acquisition_value_bdt', 'label_en' => 'Value (BDT)', 'label_bn' => 'মূল্য (টাকা)'],
                ],
            ],
            ReportConfiguration::REPORT_TYPE_WAREHOUSE_INVENTORY => [
                'label_en' => 'Warehouse Stock & Buffer Inventory',
                'label_bn' => 'গুদাম ও বাফার মজুদ',
                'columns' => [
                    ['key' => 'warehouse_code', 'label_en' => 'Warehouse Code', 'label_bn' => 'গুদাম কোড'],
                    ['key' => 'warehouse_name', 'label_en' => 'Warehouse Name', 'label_bn' => 'গুদামের নাম'],
                    ['key' => 'commodity_name', 'label_en' => 'Commodity', 'label_bn' => 'পণ্য'],
                    ['key' => 'batch_number', 'label_en' => 'Batch No', 'label_bn' => 'ব্যাচ নং'],
                    ['key' => 'current_quantity', 'label_en' => 'Current Qty', 'label_bn' => 'বর্তমান মজুদ'],
                    ['key' => 'reserved_quantity', 'label_en' => 'Reserved Qty', 'label_bn' => 'সংরক্ষিত'],
                    ['key' => 'available_quantity', 'label_en' => 'Available Qty', 'label_bn' => 'লভ্য মজুদ'],
                    ['key' => 'expiry_date', 'label_en' => 'Expiry Date', 'label_bn' => 'মেয়াদ'],
                    ['key' => 'status', 'label_en' => 'Batch Status', 'label_bn' => 'অবস্থা'],
                ],
            ],
            ReportConfiguration::REPORT_TYPE_VOLUNTEER_OPERATIONS => [
                'label_en' => 'Volunteer Roster & Deployments',
                'label_bn' => 'স্বেচ্ছাসেবক ও মোতায়েন',
                'columns' => array_values(array_filter([
                    $isPartner ? null : ['key' => 'volunteer_code', 'label_en' => 'Volunteer Code', 'label_bn' => 'কোড'],
                    $isPartner ? null : ['key' => 'full_name_en', 'label_en' => 'Name', 'label_bn' => 'নাম'],
                    ['key' => 'unit_name', 'label_en' => 'Administrative Unit', 'label_bn' => 'এলাকা'],
                    ['key' => 'organization_name', 'label_en' => 'Organization', 'label_bn' => 'সংগঠন'],
                    ['key' => 'overall_verification_status', 'label_en' => 'Verification', 'label_bn' => 'যাচাই অবস্থা'],
                    ['key' => 'availability_status', 'label_en' => 'Availability', 'label_bn' => 'প্রাপ্যতা'],
                ])),
            ],
            ReportConfiguration::REPORT_TYPE_PROJECT_PROGRESS => [
                'label_en' => 'Project Physical & Financial Progress',
                'label_bn' => 'প্রকল্প ভৌত ও আর্থিক অগ্রগতি',
                'columns' => [
                    ['key' => 'project_code', 'label_en' => 'Project Code', 'label_bn' => 'প্রকল্প কোড'],
                    ['key' => 'title_en', 'label_en' => 'Project Title', 'label_bn' => 'প্রকল্পের নাম'],
                    ['key' => 'unit_name', 'label_en' => 'Jurisdiction', 'label_bn' => 'এলাকা'],
                    ['key' => 'implementing_organization', 'label_en' => 'Implementing Org', 'label_bn' => 'বাস্তবায়নকারী সংস্থা'],
                    ['key' => 'status', 'label_en' => 'Status', 'label_bn' => 'অবস্থা'],
                    ['key' => 'approved_budget_bdt', 'label_en' => 'Budget (BDT)', 'label_bn' => 'বাজেট (টাকা)'],
                    ['key' => 'expenditure_bdt', 'label_en' => 'Expenditure (BDT)', 'label_bn' => 'ব্যয় (টাকা)'],
                    ['key' => 'physical_progress_pct', 'label_en' => 'Physical %', 'label_bn' => 'ভৌত %'],
                    ['key' => 'is_delayed', 'label_en' => 'Delayed', 'label_bn' => 'বিলম্বিত'],
                ],
            ],
            ReportConfiguration::REPORT_TYPE_RESPONSE_OPERATIONS => [
                'label_en' => 'Response Operations & Task Readiness',
                'label_bn' => 'সাড়াদান অভিযান ও কার্যক্রমের অগ্রগতি',
                'columns' => [
                    ['key' => 'operation_no', 'label_en' => 'Operation No', 'label_bn' => 'অভিযান নং'],
                    ['key' => 'title_en', 'label_en' => 'Operation Title', 'label_bn' => 'অভিযানের শিরোনাম'],
                    ['key' => 'disaster_name', 'label_en' => 'Disaster', 'label_bn' => 'দুর্যোগ'],
                    ['key' => 'unit_name', 'label_en' => 'Jurisdiction', 'label_bn' => 'এলাকা'],
                    ['key' => 'lead_organization', 'label_en' => 'Lead Organization', 'label_bn' => 'নেতৃত্বাধীন সংস্থা'],
                    ['key' => 'status', 'label_en' => 'Status', 'label_bn' => 'অবস্থা'],
                    ['key' => 'priority', 'label_en' => 'Priority', 'label_bn' => 'অগ্রাধিকার'],
                    ['key' => 'start_date', 'label_en' => 'Start Date', 'label_bn' => 'শুরুর তারিখ'],
                ],
            ],
        ];

        return $catalog;
    }

    /**
     * Execute a dynamic Report Builder query and return columns, paginated rows,
     * data accuracy warnings, and provenance metadata.
     */
    public function executeReport(User $actor, array $params, bool $paginate = true): array
    {
        $reportType = strtoupper((string) ($params['report_type'] ?? ReportConfiguration::REPORT_TYPE_EXECUTIVE_SUMMARY));
        $catalog = $this->getSchemaCatalog($actor);

        if (!isset($catalog[$reportType])) {
            throw ValidationException::withMessages([
                'report_type' => ["Unsupported report type: {$reportType}."],
            ]);
        }

        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];
        if (!empty($params['time_granularity'])) {
            $filters['time_granularity'] = $params['time_granularity'];
        }

        $context = $this->scopeFilter->resolveContext($actor, $filters);

        $availableCols = collect($catalog[$reportType]['columns']);
        $allowedKeys = $availableCols->pluck('key')->all();
        $requestedKeys = array_values(array_intersect(
            $params['selected_columns'] ?? $allowedKeys,
            $allowedKeys
        ));
        if (empty($requestedKeys)) {
            $requestedKeys = $allowedKeys;
        }

        $selectedColumnsMeta = $availableCols
            ->filter(fn ($c) => in_array($c['key'], $requestedKeys, true))
            ->values()
            ->all();

        [$rawRows, $dataSources, $completenessNotices, $methodology] = $this->buildDatasetRows($actor, $reportType, $filters, $context);

        // Sort
        $sortBy = $params['sort_by'] ?? null;
        $sortDir = strtolower((string) ($params['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        if ($sortBy && in_array($sortBy, $requestedKeys, true)) {
            $rawRows = $sortDir === 'asc'
                ? $rawRows->sortBy($sortBy)->values()
                : $rawRows->sortByDesc($sortBy)->values();
        }

        // Project strictly selected columns
        $projected = $rawRows->map(function ($row) use ($requestedKeys) {
            $out = [];
            foreach ($requestedKeys as $key) {
                $out[$key] = $row[$key] ?? null;
            }
            return $out;
        })->values();

        $totalRows = $projected->count();

        if ($paginate) {
            $perPage = max(5, min(200, (int) ($params['per_page'] ?? 25)));
            $page = max(1, (int) ($params['page'] ?? 1));
            $items = $projected->slice(($page - 1) * $perPage, $perPage)->values()->all();
            $pagination = [
                'total' => $totalRows,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($totalRows / $perPage)),
            ];
        } else {
            $items = $projected->all();
            $pagination = null;
        }

        return [
            'report_type' => $reportType,
            'report_label_en' => $catalog[$reportType]['label_en'],
            'report_label_bn' => $catalog[$reportType]['label_bn'],
            'columns' => $selectedColumnsMeta,
            'rows' => $items,
            'total_rows' => $totalRows,
            'pagination' => $pagination,
            'metadata' => $this->scopeFilter->buildMetadataPayload(
                $context,
                $dataSources,
                $completenessNotices,
                $methodology
            ),
        ];
    }

    /**
     * List saved report configurations visible to the actor.
     */
    public function listConfigurations(User $actor, array $filters = []): EloquentCollection
    {
        $query = ReportConfiguration::with([
            'administrativeUnit:id,code,name_en,name_bn,tier_level',
            'organization:id,org_code,name_en,name_bn',
            'owner:id,full_name_en,full_name_bn',
        ])->where('is_active', true);

        if (!empty($filters['report_type'])) {
            $query->where('report_type', strtoupper((string) $filters['report_type']));
        }

        if (!empty($filters['search'])) {
            $term = '%' . trim((string) $filters['search']) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('title_en', 'like', $term)
                    ->orWhere('title_bn', 'like', $term)
                    ->orWhere('config_code', 'like', $term);
            });
        }

        // Enforce visibility & scope
        if (!$actor->isNationalScope()) {
            $paths = $actor->getAccessibleAncestryPaths();
            $query->where(function ($q) use ($actor, $paths) {
                $q->where('is_system', true)
                    ->orWhere('visibility', ReportConfiguration::VISIBILITY_NATIONAL)
                    ->orWhere('owner_user_id', $actor->id)
                    ->orWhere('created_by', $actor->id);

                if ($actor->organization_id) {
                    $q->orWhere(function ($oq) use ($actor) {
                        $oq->where('visibility', ReportConfiguration::VISIBILITY_ORGANIZATION)
                            ->where('organization_id', $actor->organization_id);
                    });
                }

                $q->orWhere(function ($jq) use ($paths) {
                    $jq->where('visibility', ReportConfiguration::VISIBILITY_JURISDICTION)
                        ->whereHas('administrativeUnit', function ($aq) use ($paths) {
                            $aq->where(function ($pq) use ($paths) {
                                foreach ($paths as $p) {
                                    $pq->orWhere('ancestry_path', 'like', rtrim((string) $p, '/') . '/%');
                                }
                            });
                        });
                });
            });
        }

        return $query->orderByDesc('is_system')->orderByDesc('updated_at')->get();
    }

    public function saveConfiguration(User $actor, array $data): ReportConfiguration
    {
        $catalog = $this->getSchemaCatalog($actor);
        $reportType = $data['report_type'];
        $allowedKeys = collect($catalog[$reportType]['columns'] ?? [])->pluck('key')->all();
        $cleanColumns = array_values(array_intersect($data['selected_columns'], $allowedKeys));
        if (empty($cleanColumns)) {
            throw ValidationException::withMessages([
                'selected_columns' => ['At least one valid non-PII column must be selected for this report type.'],
            ]);
        }

        // Validate filters against actor's jurisdiction/organization before saving
        $filters = $data['filters'] ?? [];
        $context = $this->scopeFilter->resolveContext($actor, $filters);

        $visibility = $data['visibility'] ?? ReportConfiguration::VISIBILITY_ORGANIZATION;
        if ($visibility === ReportConfiguration::VISIBILITY_NATIONAL && !$actor->isNationalScope()) {
            $visibility = ReportConfiguration::VISIBILITY_JURISDICTION;
        }

        $config = ReportConfiguration::create([
            'config_code' => 'RPT-CFG-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5)),
            'title_en' => $data['title_en'],
            'title_bn' => $data['title_bn'],
            'description_en' => $data['description_en'] ?? null,
            'description_bn' => $data['description_bn'] ?? null,
            'report_type' => $reportType,
            'time_granularity' => $data['time_granularity'] ?? ReportConfiguration::GRANULARITY_MONTHLY,
            'selected_columns' => $cleanColumns,
            'filters' => $filters,
            'group_by' => $data['group_by'] ?? null,
            'sort_by' => $data['sort_by'] ?? null,
            'sort_dir' => $data['sort_dir'] ?? 'desc',
            'chart_type' => $data['chart_type'] ?? ReportConfiguration::CHART_BAR,
            'visibility' => $visibility,
            'administrative_unit_id' => $context['administrative_unit_id'] ?? $actor->administrative_unit_id,
            'organization_id' => $context['organization_id'] ?? $actor->organization_id,
            'owner_user_id' => $actor->id,
            'is_system' => false,
            'is_active' => true,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        AuditLog::log(
            'REPORT_CONFIGURATION_CREATED',
            ReportConfiguration::class,
            $config->id,
            null,
            ['config_code' => $config->config_code, 'report_type' => $config->report_type],
            $actor,
            $config->administrative_unit_id
        );

        return $config->fresh(['administrativeUnit', 'organization', 'owner']);
    }

    public function updateConfiguration(User $actor, ReportConfiguration $config, array $data): ReportConfiguration
    {
        $catalog = $this->getSchemaCatalog($actor);
        $reportType = $data['report_type'] ?? $config->report_type;
        $allowedKeys = collect($catalog[$reportType]['columns'] ?? [])->pluck('key')->all();

        $selectedCols = $data['selected_columns'] ?? $config->selected_columns ?? [];
        $cleanColumns = array_values(array_intersect($selectedCols, $allowedKeys));
        if (empty($cleanColumns)) {
            throw ValidationException::withMessages([
                'selected_columns' => ['At least one valid non-PII column must be selected for this report type.'],
            ]);
        }

        $filters = $data['filters'] ?? ($config->filters ?? []);
        $context = $this->scopeFilter->resolveContext($actor, $filters);

        $visibility = $data['visibility'] ?? $config->visibility;
        if ($visibility === ReportConfiguration::VISIBILITY_NATIONAL && !$actor->isNationalScope()) {
            $visibility = ReportConfiguration::VISIBILITY_JURISDICTION;
        }

        $old = [
            'title_en' => $config->title_en,
            'report_type' => $config->report_type,
            'selected_columns' => $config->selected_columns,
            'visibility' => $config->visibility,
        ];

        $config->update([
            'title_en' => $data['title_en'] ?? $config->title_en,
            'title_bn' => $data['title_bn'] ?? $config->title_bn,
            'description_en' => $data['description_en'] ?? $config->description_en,
            'description_bn' => $data['description_bn'] ?? $config->description_bn,
            'report_type' => $reportType,
            'time_granularity' => $data['time_granularity'] ?? $config->time_granularity,
            'selected_columns' => $cleanColumns,
            'filters' => $filters,
            'group_by' => $data['group_by'] ?? $config->group_by,
            'sort_by' => $data['sort_by'] ?? $config->sort_by,
            'sort_dir' => $data['sort_dir'] ?? $config->sort_dir,
            'chart_type' => $data['chart_type'] ?? $config->chart_type,
            'visibility' => $visibility,
            'administrative_unit_id' => $context['administrative_unit_id'] ?? $config->administrative_unit_id,
            'organization_id' => $context['organization_id'] ?? $config->organization_id,
            'updated_by' => $actor->id,
        ]);

        AuditLog::log(
            'REPORT_CONFIGURATION_UPDATED',
            ReportConfiguration::class,
            $config->id,
            $old,
            ['config_code' => $config->config_code, 'title_en' => $config->title_en, 'visibility' => $config->visibility],
            $actor,
            $config->administrative_unit_id
        );

        return $config->fresh(['administrativeUnit', 'organization', 'owner']);
    }

    public function deleteConfiguration(User $actor, ReportConfiguration $config): void
    {
        $old = ['config_code' => $config->config_code, 'title_en' => $config->title_en];
        $config->delete();

        AuditLog::log(
            'REPORT_CONFIGURATION_DELETED',
            ReportConfiguration::class,
            $config->id,
            $old,
            null,
            $actor,
            $config->administrative_unit_id
        );
    }

    /**
     * Build normalized, scope-safe dataset rows for each report type.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: array, 2: array, 3: string}
     */
    protected function buildDatasetRows(User $actor, string $reportType, array $filters, array $context): array
    {
        if ($reportType === ReportConfiguration::REPORT_TYPE_EXECUTIVE_SUMMARY) {
            $dash = $this->aggregationService->getExecutiveDashboard($actor, $filters);
            $m = $dash['modules'];

            $rows = collect([
                [
                    'module' => 'Disaster Management (M03)',
                    'total_records' => $m['disaster']['total'],
                    'verified_records' => $m['disaster']['verified_or_beyond'],
                    'unverified_or_pending' => max(0, $m['disaster']['total'] - $m['disaster']['verified_or_beyond']),
                    'completeness_pct' => $m['disaster']['total'] > 0 ? round(($m['disaster']['verified_or_beyond'] / $m['disaster']['total']) * 100, 1) : 100.0,
                    'primary_metric' => "{$m['disaster']['active']} active / {$m['disaster']['affected_population']} affected",
                ],
                [
                    'module' => 'Beneficiary Registry (M01)',
                    'total_records' => $m['beneficiary']['total_households'],
                    'verified_records' => $m['beneficiary']['approved'],
                    'unverified_or_pending' => $m['beneficiary']['pending_or_draft'],
                    'completeness_pct' => $m['beneficiary']['total_households'] > 0 ? round(($m['beneficiary']['approved'] / $m['beneficiary']['total_households']) * 100, 1) : 100.0,
                    'primary_metric' => "{$m['beneficiary']['total_members']} members / avg score {$m['beneficiary']['avg_vulnerability_score']}",
                ],
                [
                    'module' => 'Relief Distribution (M04)',
                    'total_records' => $m['relief']['total_allocations'],
                    'verified_records' => $m['relief']['vouchers_verified_by_tag_officer'],
                    'unverified_or_pending' => $m['relief']['vouchers_unverified_count'],
                    'completeness_pct' => $m['relief']['distribution_progress_pct'],
                    'primary_metric' => "{$m['relief']['total_distributed_qty']} distributed / {$m['relief']['total_allocated_qty']} allocated",
                ],
                [
                    'module' => 'Damage Assessment D-Form (M09)',
                    'total_records' => $m['damage']['total_assessments'],
                    'verified_records' => $m['damage']['verified_assessments_count'],
                    'unverified_or_pending' => $m['damage']['unverified_estimates_count'],
                    'completeness_pct' => $m['damage']['total_assessments'] > 0 ? round(($m['damage']['verified_assessments_count'] / $m['damage']['total_assessments']) * 100, 1) : 100.0,
                    'primary_metric' => 'BDT ' . number_format((float) $m['damage']['verified_estimated_loss_bdt'], 2) . ' verified loss',
                ],
                [
                    'module' => 'Resource Management (M07)',
                    'total_records' => $m['resource']['total_assets'],
                    'verified_records' => $m['resource']['available'],
                    'unverified_or_pending' => $m['resource']['under_maintenance_or_damaged'],
                    'completeness_pct' => $m['resource']['total_assets'] > 0 ? round(($m['resource']['available'] / $m['resource']['total_assets']) * 100, 1) : 100.0,
                    'primary_metric' => "{$m['resource']['active_allocations']} active allocations",
                ],
                [
                    'module' => 'Warehouse Inventory (M08)',
                    'total_records' => $m['warehouse']['total_stock_batches'],
                    'verified_records' => $m['warehouse']['active_warehouses'],
                    'unverified_or_pending' => $m['warehouse']['expiring_within_30d_batches'] + $m['warehouse']['low_stock_batches'],
                    'completeness_pct' => 100.0,
                    'primary_metric' => "{$m['warehouse']['available_stock_qty']} available units",
                ],
                [
                    'module' => 'Volunteer Management (M10)',
                    'total_records' => $m['volunteer']['total_volunteers'],
                    'verified_records' => $m['volunteer']['verified_volunteers'],
                    'unverified_or_pending' => $m['volunteer']['pending_verification'],
                    'completeness_pct' => $m['volunteer']['total_volunteers'] > 0 ? round(($m['volunteer']['verified_volunteers'] / $m['volunteer']['total_volunteers']) * 100, 1) : 100.0,
                    'primary_metric' => "{$m['volunteer']['active_deployments']} active deployments",
                ],
                [
                    'module' => 'Project Management (M06)',
                    'total_records' => $m['project']['total_projects'],
                    'verified_records' => $m['project']['ongoing'] + $m['project']['completed_or_closed'],
                    'unverified_or_pending' => $m['project']['delayed_count'],
                    'completeness_pct' => $m['project']['avg_physical_progress_pct'],
                    'primary_metric' => 'BDT ' . number_format((float) $m['project']['total_expenditure_bdt'], 2) . ' spent',
                ],
                [
                    'module' => 'Response Operations (M05)',
                    'total_records' => $m['response']['total_operations'],
                    'verified_records' => $m['response']['completed_or_closed'],
                    'unverified_or_pending' => $m['response']['active_or_ongoing'],
                    'completeness_pct' => $m['response']['avg_task_progress_pct'],
                    'primary_metric' => "{$m['response']['total_tasks']} tasks / {$m['response']['total_teams']} teams",
                ],
            ]);

            return [
                $rows,
                $dash['metadata']['data_sources'],
                $dash['completeness_notices'],
                $dash['metadata']['methodology_notes'],
            ];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_GEOGRAPHICAL_COVERAGE) {
            $geo = $this->aggregationService->getGeographicalAnalytics($actor, $filters);
            return [
                collect($geo['rows']),
                $geo['metadata']['data_sources'],
                $geo['metadata']['completeness_notices'],
                $geo['metadata']['methodology_notes'],
            ];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_DISASTER_IMPACT) {
            $events = $this->aggregationService->scopedDisastersQuery($context)
                ->with('impact')
                ->orderByDesc('declaration_date')
                ->get();

            $missingImpact = $events->filter(fn ($e) => $e->impact === null)->count();
            $notices = $missingImpact > 0 ? [[
                'code' => 'MISSING_DISASTER_IMPACT',
                'severity' => 'WARNING',
                'count' => $missingImpact,
                'message_en' => "{$missingImpact} disaster event(s) do not yet have recorded impact summaries.",
                'message_bn' => "{$missingImpact}টি দুর্যোগের প্রভাব সারসংক্ষেপ এখনো নথিভুক্ত হয়নি।",
            ]] : [];

            $rows = $events->map(fn ($e) => [
                'disaster_code' => $e->disaster_code,
                'name_en' => $e->name_en,
                'disaster_type' => $e->disaster_type,
                'severity_level' => $e->severity_level,
                'lifecycle_phase' => $e->lifecycle_phase,
                'declaration_date' => $e->declaration_date?->toDateString(),
                'affected_population' => (int) ($e->impact?->affected_population ?? 0),
                'affected_households' => (int) ($e->impact?->affected_households ?? 0),
                'total_economic_loss_bdt' => round((float) ($e->impact?->total_economic_loss_bdt ?? 0), 2),
            ]);

            return [$rows, ['disaster.disaster_events', 'disaster.disaster_impacts'], $notices, 'Scoped disaster declarations joined with official impact records.'];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_BENEFICIARY_VULNERABILITY) {
            $households = $this->aggregationService->scopedHouseholdsQuery($context)
                ->with('administrativeUnit:id,name_en,name_bn')
                ->orderByDesc('vulnerability_score')
                ->get();

            $unverifiedNid = $households->where('nid_verified', false)->count();
            $notices = $unverifiedNid > 0 ? [[
                'code' => 'UNVERIFIED_NID_RECORDS',
                'severity' => 'WARNING',
                'count' => $unverifiedNid,
                'message_en' => "{$unverifiedNid} household(s) in this report have unverified NID status.",
                'message_bn' => "{$unverifiedNid}টি পরিবারের এনআইডি এখনো যাচাই হয়নি।",
            ]] : [];

            $rows = $households->map(function ($h) use ($context) {
                $row = [
                    'unit_name' => $h->administrativeUnit?->name_en ?? 'N/A',
                    'income_category' => $h->income_category,
                    'family_member_count' => (int) $h->family_member_count,
                    'vulnerability_score' => round((float) $h->vulnerability_score, 2),
                    'verification_status' => $h->verification_status,
                    'nid_verified' => $h->nid_verified ? 'YES' : 'NO',
                ];
                if (!$context['is_external_partner']) {
                    $row['household_code'] = $h->household_code;
                    $row['hoh_name_en'] = $h->hoh_name_en;
                }
                return $row;
            });

            return [$rows, ['beneficiary.households', 'core.administrative_units'], $notices, 'Citizen NID, mobile, and bank PII are strictly excluded from analytics outputs. External partners receive anonymized aggregates only.'];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_RELIEF_DISTRIBUTION) {
            $allocations = $this->aggregationService->scopedAllocationsQuery($context)
                ->with(['disasterEvent:id,name_en', 'administrativeUnit:id,name_en', 'items'])
                ->orderByDesc('created_at')
                ->get();

            $rows = $allocations->map(function ($a) {
                $alloc = (float) $a->items->sum('quantity_allocated');
                $dist = (float) $a->items->sum('quantity_distributed');
                return [
                    'allocation_order_no' => $a->allocation_order_no,
                    'disaster_name' => $a->disasterEvent?->name_en ?? 'N/A',
                    'unit_name' => $a->administrativeUnit?->name_en ?? 'N/A',
                    'status' => $a->status,
                    'quantity_allocated' => round($alloc, 2),
                    'quantity_distributed' => round($dist, 2),
                    'distribution_pct' => $alloc > 0 ? round(($dist / $alloc) * 100, 2) : 0.0,
                ];
            });

            return [$rows, ['logistics.relief_allocations', 'logistics.relief_allocation_items'], [], 'Allocation quantities vs physically recorded distribution voucher totals.'];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_DAMAGE_ASSESSMENT) {
            $assessments = $this->aggregationService->scopedDamageQuery($context)
                ->with(['disasterEvent:id,name_en', 'administrativeUnit:id,name_en'])
                ->orderByDesc('assessment_date')
                ->get();

            $unverifiedCount = $assessments->filter(fn ($a) => !in_array($a->verification_status, DamageAssessment::REPORTABLE_STATUSES, true))->count();
            $notices = $unverifiedCount > 0 ? [[
                'code' => 'CONTAINS_UNVERIFIED_DFORMS',
                'severity' => 'WARNING',
                'count' => $unverifiedCount,
                'message_en' => "{$unverifiedCount} D-Form(s) shown are unverified/draft estimates and should not be cited as officially approved losses.",
                'message_bn' => "{$unverifiedCount}টি ডি-ফর্ম এখনো চূড়ান্ত যাচাইকৃত নয়।",
            ]] : [];

            $rows = $assessments->map(fn ($a) => [
                'd_form_code' => $a->d_form_code,
                'disaster_name' => $a->disasterEvent?->name_en ?? 'N/A',
                'unit_name' => $a->administrativeUnit?->name_en ?? 'N/A',
                'assessing_organization' => $a->assessing_organization,
                'severity_level' => $a->severity_level,
                'verification_status' => $a->verification_status,
                'affected_households' => (int) $a->affected_households,
                'total_fully_damaged' => (int) $a->total_fully_damaged,
                'total_estimated_loss_bdt' => round((float) $a->total_estimated_loss_bdt, 2),
                'assessment_date' => $a->assessment_date?->toDateString(),
            ]);

            return [$rows, ['damage.damage_assessments'], $notices, 'Each D-Form carries its verification_status explicitly so unverified estimates are distinguishable from verified/approved losses.'];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_RESOURCE_ASSET) {
            $q = $this->scopeFilter->applyAdminUnitScope(ResourceAsset::query()->where('is_active', true), $context)
                ->with('administrativeUnit:id,name_en');
            $this->scopeFilter->applyOrganizationFilter($q, $context, 'owning_organization', 'created_by');
            $assets = $q->orderBy('asset_code')->get();

            $rows = $assets->map(fn ($r) => [
                'asset_code' => $r->asset_code,
                'name_en' => $r->name_en,
                'asset_type' => $r->asset_type,
                'unit_name' => $r->administrativeUnit?->name_en ?? 'N/A',
                'owning_organization' => $r->owning_organization ?? 'N/A',
                'status' => $r->status,
                'acquisition_value_bdt' => round((float) ($r->acquisition_value_bdt ?? 0), 2),
            ]);

            return [$rows, ['resource.resource_assets'], [], 'Active emergency assets filtered by jurisdiction and organization.'];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_WAREHOUSE_INVENTORY) {
            $whQuery = $this->scopeFilter->applyAdminUnitScope(Warehouse::query()->where('is_active', true), $context);
            $this->scopeFilter->applyOrganizationFilter($whQuery, $context, 'owning_organization', 'created_by');
            $whIds = $whQuery->pluck('id')->all();

            $batches = empty($whIds)
                ? collect()
                : WarehouseInventory::with(['warehouse:id,warehouse_code,warehouse_name', 'commodity:id,name_en,relief_category_id'])
                    ->whereIn('warehouse_id', $whIds)
                    ->when($context['relief_category_id'], function ($q, $catId) {
                        $q->whereHas('commodity', fn ($cq) => $cq->where('relief_category_id', $catId));
                    })
                    ->orderBy('expiry_date')
                    ->get();

            $rows = $batches->map(fn ($b) => [
                'warehouse_code' => $b->warehouse?->warehouse_code ?? 'N/A',
                'warehouse_name' => $b->warehouse?->warehouse_name ?? 'N/A',
                'commodity_name' => $b->commodity?->name_en ?? 'N/A',
                'batch_number' => $b->batch_number,
                'current_quantity' => round((float) $b->current_quantity, 2),
                'reserved_quantity' => round((float) $b->reserved_quantity, 2),
                'available_quantity' => round(max(0, (float) $b->current_quantity - (float) $b->reserved_quantity), 2),
                'expiry_date' => $b->expiry_date?->toDateString() ?? 'N/A',
                'status' => $b->status,
            ]);

            return [$rows, ['logistics.warehouses', 'logistics.warehouse_inventories', 'logistics.commodities'], [], 'FEFO/FIFO batch stock balances across scoped warehouses.'];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_VOLUNTEER_OPERATIONS) {
            $vols = $this->aggregationService->scopedVolunteersQuery($context)
                ->with(['administrativeUnit:id,name_en', 'organization:id,name_en'])
                ->orderBy('volunteer_code')
                ->get();

            $rows = $vols->map(function ($v) use ($context) {
                $row = [
                    'unit_name' => $v->administrativeUnit?->name_en ?? 'N/A',
                    'organization_name' => $v->organization?->name_en ?? 'Independent',
                    'overall_verification_status' => $v->overall_verification_status,
                    'availability_status' => $v->availability_status,
                ];
                if (!$context['is_external_partner']) {
                    $row['volunteer_code'] = $v->volunteer_code;
                    $row['full_name_en'] = $v->full_name_en;
                }
                return $row;
            });

            return [$rows, ['volunteer.volunteers', 'volunteer.volunteer_organizations'], [], 'Volunteer PII (NID/mobile/emergency contact) is masked/excluded from reporting outputs.'];
        }

        if ($reportType === ReportConfiguration::REPORT_TYPE_PROJECT_PROGRESS) {
            $projects = $this->aggregationService->scopedProjectsQuery($context)
                ->with('administrativeUnit:id,name_en')
                ->orderByDesc('approved_budget_bdt')
                ->get();

            $rows = $projects->map(fn ($p) => [
                'project_code' => $p->project_code,
                'title_en' => $p->title_en,
                'unit_name' => $p->administrativeUnit?->name_en ?? 'N/A',
                'implementing_organization' => $p->implementing_organization,
                'status' => $p->status,
                'approved_budget_bdt' => round((float) $p->approved_budget_bdt, 2),
                'expenditure_bdt' => round((float) $p->expenditure_bdt, 2),
                'physical_progress_pct' => round((float) $p->physical_progress_pct, 2),
                'is_delayed' => $p->is_delayed ? 'YES' : 'NO',
            ]);

            return [$rows, ['project.projects'], [], 'Weighted physical milestone progress vs approved treasury expenditure.'];
        }

        // RESPONSE_OPERATIONS
        $ops = $this->aggregationService->scopedResponseOperationsQuery($context)
            ->with(['disasterEvent:id,name_en', 'administrativeUnit:id,name_en'])
            ->orderByDesc('start_date')
            ->get();

        $rows = $ops->map(fn ($o) => [
            'operation_no' => $o->operation_no,
            'title_en' => $o->title_en,
            'disaster_name' => $o->disasterEvent?->name_en ?? 'N/A',
            'unit_name' => $o->administrativeUnit?->name_en ?? 'N/A',
            'lead_organization' => $o->lead_organization,
            'status' => $o->status,
            'priority' => $o->priority,
            'start_date' => $o->start_date?->toDateString(),
        ]);

        return [$rows, ['response.response_operations'], [], 'Emergency response operations scoped to actor jurisdiction and organization.'];
    }

    /**
     * Lightweight row-count estimator used to auto-queue heavy exports asynchronously.
     */
    public function estimateRowCount(User $actor, string $reportType, array $filters = []): int
    {
        $context = $this->scopeFilter->resolveContext($actor, $filters);

        return match (strtoupper($reportType)) {
            ReportConfiguration::REPORT_TYPE_EXECUTIVE_SUMMARY => 9,
            ReportConfiguration::REPORT_TYPE_DISASTER_IMPACT => $this->aggregationService->scopedDisastersQuery($context)->count(),
            ReportConfiguration::REPORT_TYPE_BENEFICIARY_VULNERABILITY => $this->aggregationService->scopedHouseholdsQuery($context)->count(),
            ReportConfiguration::REPORT_TYPE_RELIEF_DISTRIBUTION => $this->aggregationService->scopedAllocationsQuery($context)->count(),
            ReportConfiguration::REPORT_TYPE_DAMAGE_ASSESSMENT => $this->aggregationService->scopedDamageQuery($context)->count(),
            ReportConfiguration::REPORT_TYPE_PROJECT_PROGRESS => $this->aggregationService->scopedProjectsQuery($context)->count(),
            ReportConfiguration::REPORT_TYPE_RESPONSE_OPERATIONS => $this->aggregationService->scopedResponseOperationsQuery($context)->count(),
            ReportConfiguration::REPORT_TYPE_VOLUNTEER_OPERATIONS => $this->aggregationService->scopedVolunteersQuery($context)->count(),
            ReportConfiguration::REPORT_TYPE_RESOURCE_ASSET => $this->scopeFilter->applyAdminUnitScope(ResourceAsset::query()->where('is_active', true), $context)->count(),
            default => 0,
        };
    }
}
