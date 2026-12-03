<?php

namespace App\Modules\Ai\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiGeneratedReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'report_no' => $this->report_no,
            'report_type' => $this->report_type,
            'language' => $this->language,
            'title_en' => $this->title_en,
            'title_bn' => $this->title_bn,
            'summary_en' => $this->summary_en,
            'summary_bn' => $this->summary_bn,
            'sections' => $this->sections_json,
            'status' => $this->status,
            'requires_human_authorization' => true,
            'advisory_disclaimer_en' => $this->advisory_disclaimer_en,
            'advisory_disclaimer_bn' => $this->advisory_disclaimer_bn,
            'reporting_period' => [
                'from' => $this->reporting_period_from?->toDateString(),
                'to' => $this->reporting_period_to?->toDateString(),
            ],
            'data_sources' => $this->data_sources_json ?? [],
            'assumptions' => $this->assumptions_json ?? [],
            'limitations' => $this->limitations_json ?? [],
            'actual_vs_estimate' => $this->actual_vs_estimate_json,
            'confidence_score' => $this->confidence_score,
            'uncertainty_note_en' => $this->uncertainty_note_en,
            'uncertainty_note_bn' => $this->uncertainty_note_bn,
            'provider_name' => $this->provider_name,
            'model_name' => $this->model_name,
            'model_version' => $this->model_version,
            'is_async' => (bool) $this->is_async,
            'error_message' => $this->error_message,
            'administrative_unit' => $this->whenLoaded('administrativeUnit', fn () => [
                'id' => $this->administrativeUnit->id,
                'name_en' => $this->administrativeUnit->name_en,
                'name_bn' => $this->administrativeUnit->name_bn,
                'tier_level' => $this->administrativeUnit->tier_level,
            ]),
            'generated_by_user' => $this->whenLoaded('generator', fn () => [
                'id' => $this->generator->id,
                'full_name_en' => $this->generator->full_name_en,
                'full_name_bn' => $this->generator->full_name_bn,
                'role_code' => $this->generator->role_code,
            ]),
            'reviewed_by_user' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? [
                'id' => $this->reviewer->id,
                'full_name_en' => $this->reviewer->full_name_en,
                'role_code' => $this->reviewer->role_code,
            ] : null),
            'approved_by_user' => $this->whenLoaded('approver', fn () => $this->approver ? [
                'id' => $this->approver->id,
                'full_name_en' => $this->approver->full_name_en,
                'role_code' => $this->approver->role_code,
            ] : null),
            'generated_by' => $this->generated_by,
            'generated_at' => $this->generated_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_notes' => $this->review_notes,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approval_notes' => $this->approval_notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
