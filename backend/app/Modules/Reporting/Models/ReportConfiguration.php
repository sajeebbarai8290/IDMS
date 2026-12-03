<?php

namespace App\Modules\Reporting\Models;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Core\Traits\HasJurisdictionScope;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReportConfiguration extends Model
{
    use HasUuids, SoftDeletes, HasJurisdictionScope;

    public const REPORT_TYPE_EXECUTIVE_SUMMARY = 'EXECUTIVE_SUMMARY';
    public const REPORT_TYPE_DISASTER_IMPACT = 'DISASTER_IMPACT';
    public const REPORT_TYPE_BENEFICIARY_VULNERABILITY = 'BENEFICIARY_VULNERABILITY';
    public const REPORT_TYPE_RELIEF_DISTRIBUTION = 'RELIEF_DISTRIBUTION';
    public const REPORT_TYPE_DAMAGE_ASSESSMENT = 'DAMAGE_ASSESSMENT';
    public const REPORT_TYPE_RESOURCE_ASSET = 'RESOURCE_ASSET';
    public const REPORT_TYPE_WAREHOUSE_INVENTORY = 'WAREHOUSE_INVENTORY';
    public const REPORT_TYPE_VOLUNTEER_OPERATIONS = 'VOLUNTEER_OPERATIONS';
    public const REPORT_TYPE_PROJECT_PROGRESS = 'PROJECT_PROGRESS';
    public const REPORT_TYPE_RESPONSE_OPERATIONS = 'RESPONSE_OPERATIONS';
    public const REPORT_TYPE_GEOGRAPHICAL_COVERAGE = 'GEOGRAPHICAL_COVERAGE';

    public const REPORT_TYPES = [
        self::REPORT_TYPE_EXECUTIVE_SUMMARY,
        self::REPORT_TYPE_DISASTER_IMPACT,
        self::REPORT_TYPE_BENEFICIARY_VULNERABILITY,
        self::REPORT_TYPE_RELIEF_DISTRIBUTION,
        self::REPORT_TYPE_DAMAGE_ASSESSMENT,
        self::REPORT_TYPE_RESOURCE_ASSET,
        self::REPORT_TYPE_WAREHOUSE_INVENTORY,
        self::REPORT_TYPE_VOLUNTEER_OPERATIONS,
        self::REPORT_TYPE_PROJECT_PROGRESS,
        self::REPORT_TYPE_RESPONSE_OPERATIONS,
        self::REPORT_TYPE_GEOGRAPHICAL_COVERAGE,
    ];

    public const GRANULARITY_DAILY = 'DAILY';
    public const GRANULARITY_WEEKLY = 'WEEKLY';
    public const GRANULARITY_MONTHLY = 'MONTHLY';
    public const GRANULARITY_QUARTERLY = 'QUARTERLY';
    public const GRANULARITY_ANNUAL = 'ANNUAL';
    public const GRANULARITY_CUSTOM = 'CUSTOM';

    public const TIME_GRANULARITIES = [
        self::GRANULARITY_DAILY,
        self::GRANULARITY_WEEKLY,
        self::GRANULARITY_MONTHLY,
        self::GRANULARITY_QUARTERLY,
        self::GRANULARITY_ANNUAL,
        self::GRANULARITY_CUSTOM,
    ];

    public const CHART_BAR = 'BAR';
    public const CHART_LINE = 'LINE';
    public const CHART_PIE = 'PIE';
    public const CHART_TABLE = 'TABLE';
    public const CHART_HEATMAP = 'HEATMAP';

    public const CHART_TYPES = [
        self::CHART_BAR,
        self::CHART_LINE,
        self::CHART_PIE,
        self::CHART_TABLE,
        self::CHART_HEATMAP,
    ];

    public const VISIBILITY_PRIVATE = 'PRIVATE';
    public const VISIBILITY_ORGANIZATION = 'ORGANIZATION';
    public const VISIBILITY_JURISDICTION = 'JURISDICTION';
    public const VISIBILITY_NATIONAL = 'NATIONAL';

    public const VISIBILITIES = [
        self::VISIBILITY_PRIVATE,
        self::VISIBILITY_ORGANIZATION,
        self::VISIBILITY_JURISDICTION,
        self::VISIBILITY_NATIONAL,
    ];

    protected $table = 'analytics.report_configurations';

    public function getTable(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            ? 'analytics.report_configurations'
            : 'report_configurations';
    }

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'config_code',
        'title_en',
        'title_bn',
        'description_en',
        'description_bn',
        'report_type',
        'time_granularity',
        'selected_columns',
        'filters',
        'group_by',
        'sort_by',
        'sort_dir',
        'chart_type',
        'visibility',
        'administrative_unit_id',
        'organization_id',
        'owner_user_id',
        'is_system',
        'is_active',
        'last_run_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'selected_columns' => 'array',
            'filters' => 'array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function administrativeUnit(): BelongsTo
    {
        return $this->belongsTo(AdministrativeUnit::class, 'administrative_unit_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
