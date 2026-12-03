<?php

namespace App\Modules\Reporting\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportExportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'export_no' => $this->export_no,
            'report_configuration_id' => $this->report_configuration_id,
            'report_type' => $this->report_type,
            'format' => $this->format,
            'title_en' => $this->title_en,
            'title_bn' => $this->title_bn,
            'filters' => $this->filters ?? [],
            'selected_columns' => $this->selected_columns ?? [],
            'status' => $this->status,
            'is_async' => (bool) $this->is_async,
            'total_rows' => (int) $this->total_rows,
            'file_name' => $this->file_name,
            'mime_type' => $this->mime_type,
            'file_size_bytes' => $this->file_size_bytes,
            'sha256_hash' => $this->sha256_hash,
            'data_sources' => $this->data_sources ?? [],
            'completeness_warnings' => $this->completeness_warnings ?? [],
            'methodology_notes' => $this->methodology_notes,
            'error_message' => $this->error_message,
            'administrative_unit_id' => $this->administrative_unit_id,
            'organization_id' => $this->organization_id,
            'requested_by' => $this->requested_by,
            'requester' => $this->whenLoaded('requester', fn () => [
                'id' => $this->requester->id,
                'full_name_en' => $this->requester->full_name_en,
                'full_name_bn' => $this->requester->full_name_bn,
            ]),
            'generated_at' => $this->generated_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
