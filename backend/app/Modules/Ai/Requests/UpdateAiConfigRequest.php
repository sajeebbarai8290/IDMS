<?php

namespace App\Modules\Ai\Requests;

use App\Modules\Ai\Models\AiConfiguration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAiConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_enabled' => ['sometimes', 'boolean'],
            'enable_report_generation' => ['sometimes', 'boolean'],
            'enable_predictive_analytics' => ['sometimes', 'boolean'],
            'enable_nl_search' => ['sometimes', 'boolean'],
            'active_provider' => ['sometimes', 'string', Rule::in(AiConfiguration::PROVIDERS)],
            'active_model_name' => ['sometimes', 'string', 'max:100'],
            'active_model_version' => ['sometimes', 'string', 'max:60'],
            'max_query_length' => ['sometimes', 'integer', 'min:50', 'max:2000'],
            'rate_limit_per_minute' => ['sometimes', 'integer', 'min:1', 'max:300'],
            'data_residency_policy' => ['sometimes', 'string', Rule::in(AiConfiguration::RESIDENCY_POLICIES)],
            'allow_external_provider' => ['sometimes', 'boolean'],
            'pii_masking_strict' => ['sometimes', 'boolean'],
            'prompt_injection_guard' => ['sometimes', 'boolean'],
        ];
    }
}
