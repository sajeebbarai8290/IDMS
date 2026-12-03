<?php

namespace App\Modules\Ai\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiConfigurationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'config_key' => $this->config_key,
            'is_enabled' => (bool) $this->is_enabled,
            'enable_report_generation' => (bool) $this->enable_report_generation,
            'enable_predictive_analytics' => (bool) $this->enable_predictive_analytics,
            'enable_nl_search' => (bool) $this->enable_nl_search,
            'active_provider' => $this->active_provider,
            'active_model_name' => $this->active_model_name,
            'active_model_version' => $this->active_model_version,
            'require_human_approval' => true,
            'max_query_length' => $this->max_query_length,
            'rate_limit_per_minute' => $this->rate_limit_per_minute,
            'data_residency_policy' => $this->data_residency_policy,
            'allow_external_provider' => (bool) $this->allow_external_provider,
            'pii_masking_strict' => (bool) $this->pii_masking_strict,
            'prompt_injection_guard' => (bool) $this->prompt_injection_guard,
            'updated_by' => $this->updated_by,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
