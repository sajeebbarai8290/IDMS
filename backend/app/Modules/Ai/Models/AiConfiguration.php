<?php

namespace App\Modules\Ai\Models;

use App\Core\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiConfiguration extends Model
{
    use HasUuids;

    public const DEFAULT_KEY = 'GLOBAL_AI_POLICY';

    public const PROVIDERS = [
        'sovereign_local',
        'gov_llm_gateway',
        'external_approved',
    ];

    public const RESIDENCY_POLICIES = [
        'BD_SOVEREIGN_ONLY',
        'GOV_HOSTED_AND_APPROVED_CLOUD',
    ];

    protected $table = 'ai.ai_configurations';

    public function getTable(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            ? 'ai.ai_configurations'
            : 'ai_configurations';
    }

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'config_key',
        'is_enabled',
        'enable_report_generation',
        'enable_predictive_analytics',
        'enable_nl_search',
        'active_provider',
        'active_model_name',
        'active_model_version',
        'require_human_approval',
        'max_query_length',
        'rate_limit_per_minute',
        'data_residency_policy',
        'allow_external_provider',
        'pii_masking_strict',
        'prompt_injection_guard',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'enable_report_generation' => 'boolean',
            'enable_predictive_analytics' => 'boolean',
            'enable_nl_search' => 'boolean',
            'require_human_approval' => 'boolean',
            'max_query_length' => 'integer',
            'rate_limit_per_minute' => 'integer',
            'allow_external_provider' => 'boolean',
            'pii_masking_strict' => 'boolean',
            'prompt_injection_guard' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        $record = static::query()->where('config_key', self::DEFAULT_KEY)->first();
        if ($record) {
            return $record;
        }

        return static::create([
            'config_key' => self::DEFAULT_KEY,
            'is_enabled' => (bool) config('services.ai.enabled', true),
            'enable_report_generation' => true,
            'enable_predictive_analytics' => true,
            'enable_nl_search' => true,
            'active_provider' => (string) config('services.ai.provider', 'sovereign_local'),
            'active_model_name' => (string) config('services.ai.model_name', 'idms-sovereign-advisory-v2'),
            'active_model_version' => (string) config('services.ai.model_version', '2.0.0'),
            'require_human_approval' => true,
            'max_query_length' => 500,
            'rate_limit_per_minute' => (int) config('services.ai.rate_limit_per_minute', 30),
            'data_residency_policy' => 'BD_SOVEREIGN_ONLY',
            'allow_external_provider' => false,
            'pii_masking_strict' => true,
            'prompt_injection_guard' => true,
        ]);
    }
}
