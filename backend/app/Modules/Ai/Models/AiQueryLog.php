<?php

namespace App\Modules\Ai\Models;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiQueryLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_BLOCKED_POLICY = 'BLOCKED_POLICY';
    public const STATUS_BLOCKED_INJECTION = 'BLOCKED_INJECTION';
    public const STATUS_PROVIDER_ERROR = 'PROVIDER_ERROR';
    public const STATUS_DISABLED = 'DISABLED';

    protected $table = 'ai.ai_query_logs';

    public function getTable(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            ? 'ai.ai_query_logs'
            : 'ai_query_logs';
    }

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'query_code',
        'user_id',
        'administrative_unit_id',
        'organization_id',
        'sanitized_question',
        'detected_language',
        'intent_code',
        'execution_status',
        'controlled_tool_name',
        'applied_scope_json',
        'result_summary_en',
        'result_summary_bn',
        'result_payload_json',
        'data_sources_json',
        'limitations_json',
        'confidence_score',
        'provider_name',
        'model_version',
        'latency_ms',
        'pii_masked_count',
        'security_flags_json',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'applied_scope_json' => 'array',
            'result_payload_json' => 'array',
            'data_sources_json' => 'array',
            'limitations_json' => 'array',
            'confidence_score' => 'float',
            'latency_ms' => 'integer',
            'pii_masked_count' => 'integer',
            'security_flags_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function administrativeUnit(): BelongsTo
    {
        return $this->belongsTo(AdministrativeUnit::class, 'administrative_unit_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
