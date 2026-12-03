<?php

namespace App\Modules\Ai\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiQueryLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'query_code' => $this->query_code,
            'sanitized_question' => $this->sanitized_question,
            'detected_language' => $this->detected_language,
            'intent_code' => $this->intent_code,
            'execution_status' => $this->execution_status,
            'controlled_tool_name' => $this->controlled_tool_name,
            'applied_scope' => $this->applied_scope_json,
            'result_summary_en' => $this->result_summary_en,
            'result_summary_bn' => $this->result_summary_bn,
            'result_payload' => $this->result_payload_json,
            'data_sources' => $this->data_sources_json ?? [],
            'limitations' => $this->limitations_json ?? [],
            'confidence_score' => $this->confidence_score,
            'provider_name' => $this->provider_name,
            'model_version' => $this->model_version,
            'latency_ms' => $this->latency_ms,
            'pii_masked_count' => $this->pii_masked_count,
            'security_flags' => $this->security_flags_json,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'full_name_en' => $this->user->full_name_en,
                'role_code' => $this->user->role_code,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
