<?php

namespace App\Modules\Ai\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiDecisionSnapshotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'snapshot_no' => $this->snapshot_no,
            'category' => $this->category,
            'severity' => $this->severity,
            'title_en' => $this->title_en,
            'title_bn' => $this->title_bn,
            'advisory_status' => $this->advisory_status,
            'review_status' => $this->review_status,
            'requires_human_authorization' => true,
            'actual_basis' => $this->actual_basis_json,
            'forecast_metrics' => $this->forecast_metrics_json,
            'confidence_score' => $this->confidence_score,
            'data_sources' => $this->data_sources_json ?? [],
            'assumptions' => $this->assumptions_json ?? [],
            'limitations' => $this->limitations_json ?? [],
            'provider_name' => $this->provider_name,
            'model_version' => $this->model_version,
            'administrative_unit_id' => $this->administrative_unit_id,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_notes' => $this->review_notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
