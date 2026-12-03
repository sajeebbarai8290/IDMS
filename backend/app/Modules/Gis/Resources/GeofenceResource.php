<?php

namespace App\Modules\Gis\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GeofenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fence_code' => $this->fence_code,
            'name_en' => $this->name_en,
            'name_bn' => $this->name_bn,
            'fence_type' => $this->fence_type,
            'geometry_type' => $this->geometry_type,
            'administrative_unit_id' => $this->administrative_unit_id,
            'administrative_unit' => $this->whenLoaded('administrativeUnit', fn () => [
                'id' => $this->administrativeUnit->id,
                'code' => $this->administrativeUnit->code,
                'name_en' => $this->administrativeUnit->name_en,
                'name_bn' => $this->administrativeUnit->name_bn,
                'tier_level' => $this->administrativeUnit->tier_level,
            ]),
            'disaster_event_id' => $this->disaster_event_id,
            'center_lat' => $this->center_lat,
            'center_lng' => $this->center_lng,
            'radius_meters' => $this->radius_meters,
            'geometry_geojson' => $this->geometry_geojson,
            'area_sq_km' => $this->area_sq_km,
            'severity_level' => $this->severity_level,
            'alert_on_entry' => $this->alert_on_entry,
            'alert_on_exit' => $this->alert_on_exit,
            'is_active' => $this->is_active,
            'description' => $this->description,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
