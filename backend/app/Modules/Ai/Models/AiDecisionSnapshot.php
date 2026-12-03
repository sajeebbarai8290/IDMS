<?php

namespace App\Modules\Ai\Models;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiDecisionSnapshot extends Model
{
    use HasUuids;

    public const REVIEW_PENDING = 'PENDING_REVIEW';
    public const REVIEW_ACKNOWLEDGED = 'ACKNOWLEDGED';
    public const REVIEW_ACTION_PLANNED = 'ACTION_PLANNED';
    public const REVIEW_DISMISSED = 'DISMISSED';

    public const REVIEW_STATUSES = [
        self::REVIEW_PENDING,
        self::REVIEW_ACKNOWLEDGED,
        self::REVIEW_ACTION_PLANNED,
        self::REVIEW_DISMISSED,
    ];

    protected $table = 'ai.ai_decision_snapshots';

    public function getTable(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            ? 'ai.ai_decision_snapshots'
            : 'ai_decision_snapshots';
    }

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'snapshot_no',
        'category',
        'severity',
        'title_en',
        'title_bn',
        'advisory_status',
        'review_status',
        'actual_basis_json',
        'forecast_metrics_json',
        'confidence_score',
        'data_sources_json',
        'assumptions_json',
        'limitations_json',
        'provider_name',
        'model_version',
        'administrative_unit_id',
        'organization_id',
        'generated_by',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'actual_basis_json' => 'array',
            'forecast_metrics_json' => 'array',
            'confidence_score' => 'float',
            'data_sources_json' => 'array',
            'assumptions_json' => 'array',
            'limitations_json' => 'array',
            'reviewed_at' => 'datetime',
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
}
