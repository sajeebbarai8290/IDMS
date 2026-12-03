<?php

namespace App\Modules\Gis\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SpatialFeatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'feature_code' => $this->feature_code,
            'feature_category' => $this->feature_category,
            'geometry_type' => $this->geometry_type,
            'title_en' => $this->title_en,
            'title_bn' => $this->title_bn,
            'description' => $this->description,
            'administrative_unit_id' => $this->administrative_unit_id,
            'administrative_unit' => $this->whenLoaded('administrativeUnit', fn () => [
                'id' => $this->administrativeUnit->id,
                'code' => $this->administrativeUnit->code,
                'name_en' => $this->administrativeUnit->name_en,
                'name_bn' => $this->administrativeUnit->name_bn,
                'tier_level' => $this->administrativeUnit->tier_level,
            ]),
            'disaster_event_id' => $this->disaster_event_id,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'geometry_geojson' => $this->geometry_geojson,
            'area_sq_km' => $this->area_sq_km,
            'length_km' => $this->length_km,
            'severity_level' => $this->severity_level,
            'status' => $this->status,
            'properties' => $this->properties ?? [],
            'created_by' => $this->created_by,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
