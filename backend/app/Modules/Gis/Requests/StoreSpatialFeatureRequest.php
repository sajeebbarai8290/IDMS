<?php

namespace App\Modules\Gis\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSpatialFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'feature_code' => ['nullable', 'string', 'max:50'],
            'feature_category' => ['required', 'string', 'in:GEO_TAG,EVACUATION_ROUTE,EMBANKMENT_LINE,AFFECTED_ROAD,CYCLONE_TRACK,HAZARD_ZONE,RELIEF_CORRIDOR,CUSTOM'],
            'geometry_type' => ['nullable', 'string', 'in:POINT,LINESTRING,POLYGON,MULTIPOLYGON,MULTILINESTRING'],
            'title_en' => ['required', 'string', 'max:180'],
            'title_bn' => ['nullable', 'string', 'max:220'],
            'description' => ['nullable', 'string', 'max:2000'],
            'administrative_unit_id' => ['nullable', 'uuid'],
            'disaster_event_id' => ['nullable', 'uuid'],
            'entity_type' => ['nullable', 'string', 'max:80'],
            'entity_id' => ['nullable', 'uuid'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'geometry_geojson' => ['required_without_all:latitude,longitude', 'array'],
            'geometry_geojson.type' => ['required_with:geometry_geojson', 'string', 'in:Point,LineString,Polygon,MultiPoint,MultiLineString,MultiPolygon'],
            'geometry_geojson.coordinates' => ['required_with:geometry_geojson', 'array'],
            'severity_level' => ['nullable', 'string', 'in:LOW,MODERATE,HIGH,SEVERE,CRITICAL'],
            'status' => ['nullable', 'string', 'in:ACTIVE,INACTIVE,ARCHIVED'],
            'properties' => ['nullable', 'array'],
        ];
    }
}
