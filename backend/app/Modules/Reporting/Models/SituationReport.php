<?php

namespace App\Modules\Reporting\Models;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Core\Traits\HasJurisdictionScope;
use App\Modules\Disaster\Models\DisasterEvent;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SituationReport extends Model
{
    use HasUuids, SoftDeletes, HasJurisdictionScope;

    public const PERIOD_DAILY = 'DAILY';
    public const PERIOD_WEEKLY = 'WEEKLY';
    public const PERIOD_EVENT = 'EVENT';
    public const PERIOD_AD_HOC = 'AD_HOC';

    public const PERIOD_TYPES = [
        self::PERIOD_DAILY,
        self::PERIOD_WEEKLY,
        self::PERIOD_EVENT,
        self::PERIOD_AD_HOC,
    ];

    public const STATUS_GENERATED = 'GENERATED';
    public const STATUS_PUBLISHED = 'PUBLISHED';
    public const STATUS_ARCHIVED = 'ARCHIVED';

    public const STATUSES = [
        self::STATUS_GENERATED,
        self::STATUS_PUBLISHED,
        self::STATUS_ARCHIVED,
    ];

    protected $table = 'analytics.situation_reports';

    public function getTable(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            ? 'analytics.situation_reports'
            : 'situation_reports';
    }

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'sitrep_no',
        'period_type',
        'report_date',
        'disaster_event_id',
        'administrative_unit_id',
        'organization_id',
        'title_en',
        'title_bn',
        'executive_summary_en',
        'executive_summary_bn',
        'metrics_snapshot',
        'data_sources',
        'completeness_notices',
        'methodology_notes',
        'filters',
        'status',
        'generated_by',
        'generated_at',
        'published_by',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'metrics_snapshot' => 'array',
            'data_sources' => 'array',
            'completeness_notices' => 'array',
            'filters' => 'array',
            'generated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function disasterEvent(): BelongsTo
    {
        return $this->belongsTo(DisasterEvent::class, 'disaster_event_id');
    }

    public function administrativeUnit(): BelongsTo
    {
        return $this->belongsTo(AdministrativeUnit::class, 'administrative_unit_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
