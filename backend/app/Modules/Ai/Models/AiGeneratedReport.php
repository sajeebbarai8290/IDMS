<?php

namespace App\Modules\Ai\Models;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AiGeneratedReport extends Model
{
    use HasUuids, SoftDeletes;

    public const REPORT_TYPES = [
        'DISASTER_SUMMARY',
        'BENEFICIARY_STATISTICS',
        'RELIEF_DISTRIBUTION',
        'DAMAGE_ASSESSMENT',
        'PROJECT_PROGRESS',
        'EXECUTIVE_MANAGEMENT',
    ];

    public const LANGUAGES = [
        'EN',
        'BN',
        'BILINGUAL',
    ];

    public const STATUS_QUEUED = 'QUEUED';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_DRAFT_ADVISORY = 'DRAFT_ADVISORY';
    public const STATUS_UNDER_REVIEW = 'UNDER_REVIEW';
    public const STATUS_APPROVED = 'APPROVED_FOR_OFFICIAL_USE';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_FAILED = 'FAILED';

    public const STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_PROCESSING,
        self::STATUS_DRAFT_ADVISORY,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_FAILED,
    ];

    protected $table = 'ai.ai_generated_reports';

    public function getTable(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            ? 'ai.ai_generated_reports'
            : 'ai_generated_reports';
    }

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'report_no',
        'report_type',
        'language',
        'title_en',
        'title_bn',
        'summary_en',
        'summary_bn',
        'sections_json',
        'status',
        'advisory_disclaimer_en',
        'advisory_disclaimer_bn',
        'filters_json',
        'reporting_period_from',
        'reporting_period_to',
        'data_sources_json',
        'assumptions_json',
        'limitations_json',
        'actual_vs_estimate_json',
        'confidence_score',
        'uncertainty_note_en',
        'uncertainty_note_bn',
        'provider_name',
        'model_name',
        'model_version',
        'is_async',
        'error_message',
        'administrative_unit_id',
        'organization_id',
        'generated_by',
        'generated_at',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'approved_by',
        'approved_at',
        'approval_notes',
    ];

    protected function casts(): array
    {
        return [
            'sections_json' => 'array',
            'filters_json' => 'array',
            'reporting_period_from' => 'date',
            'reporting_period_to' => 'date',
            'data_sources_json' => 'array',
            'assumptions_json' => 'array',
            'limitations_json' => 'array',
            'actual_vs_estimate_json' => 'array',
            'confidence_score' => 'float',
            'is_async' => 'boolean',
            'generated_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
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

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
