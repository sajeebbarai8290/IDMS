<?php

namespace App\Modules\Reporting\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SituationReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sitrep_no' => $this->sitrep_no,
            'period_type' => $this->period_type,
            'report_date' => $this->report_date?->toDateString(),
            'disaster_event_id' => $this->disaster_event_id,
            'disaster_event' => $this->whenLoaded('disasterEvent', fn () => [
                'id' => $this->disasterEvent->id,
                'disaster_code' => $this->disasterEvent->disaster_code,
                'name_en' => $this->disasterEvent->name_en,
                'name_bn' => $this->disasterEvent->name_bn,
                'severity_level' => $this->disasterEvent->severity_level,
                'lifecycle_phase' => $this->disasterEvent->lifecycle_phase,
            ]),
            'administrative_unit_id' => $this->administrative_unit_id,
            'administrative_unit' => $this->whenLoaded('administrativeUnit', fn () => [
                'id' => $this->administrativeUnit->id,
                'code' => $this->administrativeUnit->code,
                'name_en' => $this->administrativeUnit->name_en,
                'name_bn' => $this->administrativeUnit->name_bn,
                'tier_level' => $this->administrativeUnit->tier_level,
            ]),
            'organization_id' => $this->organization_id,
            'title_en' => $this->title_en,
            'title_bn' => $this->title_bn,
            'executive_summary_en' => $this->executive_summary_en,
            'executive_summary_bn' => $this->executive_summary_bn,
            'metrics_snapshot' => $this->metrics_snapshot ?? [],
            'data_sources' => $this->data_sources ?? [],
            'completeness_notices' => $this->completeness_notices ?? [],
            'methodology_notes' => $this->methodology_notes,
            'filters' => $this->filters ?? [],
            'status' => $this->status,
            'generated_by' => $this->generated_by,
            'generator' => $this->whenLoaded('generator', fn () => [
                'id' => $this->generator->id,
                'full_name_en' => $this->generator->full_name_en,
                'full_name_bn' => $this->generator->full_name_bn,
                'role_code' => $this->generator->role_code,
            ]),
            'generated_at' => $this->generated_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
