<?php

namespace App\Modules\Reporting\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportConfigurationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'config_code' => $this->config_code,
            'title_en' => $this->title_en,
            'title_bn' => $this->title_bn,
            'description_en' => $this->description_en,
            'description_bn' => $this->description_bn,
            'report_type' => $this->report_type,
            'time_granularity' => $this->time_granularity,
            'selected_columns' => $this->selected_columns ?? [],
            'filters' => $this->filters ?? [],
            'group_by' => $this->group_by,
            'sort_by' => $this->sort_by,
            'sort_dir' => $this->sort_dir,
            'chart_type' => $this->chart_type,
            'visibility' => $this->visibility,
            'administrative_unit_id' => $this->administrative_unit_id,
            'administrative_unit' => $this->whenLoaded('administrativeUnit', fn () => [
                'id' => $this->administrativeUnit->id,
                'code' => $this->administrativeUnit->code,
                'name_en' => $this->administrativeUnit->name_en,
                'name_bn' => $this->administrativeUnit->name_bn,
                'tier_level' => $this->administrativeUnit->tier_level,
            ]),
            'organization_id' => $this->organization_id,
            'organization' => $this->whenLoaded('organization', fn () => [
                'id' => $this->organization->id,
                'org_code' => $this->organization->org_code,
                'name_en' => $this->organization->name_en,
                'name_bn' => $this->organization->name_bn,
            ]),
            'owner_user_id' => $this->owner_user_id,
            'owner' => $this->whenLoaded('owner', fn () => [
                'id' => $this->owner->id,
                'full_name_en' => $this->owner->full_name_en,
                'full_name_bn' => $this->owner->full_name_bn,
            ]),
            'is_system' => (bool) $this->is_system,
            'is_active' => (bool) $this->is_active,
            'last_run_at' => $this->last_run_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
