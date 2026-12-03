<?php

namespace App\Modules\Gis\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreGeofenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fence_code' => ['nullable', 'string', 'max:50'],
            'name_en' => ['required', 'string', 'max:180'],
            'name_bn' => ['nullable', 'string', 'max:220'],
            'fence_type' => ['required', 'string', 'in:HAZARD_EXCLUSION,EVACUATION_MANDATORY,RELIEF_SERVICE_AREA,WAREHOUSE_BUFFER,DISTRIBUTION_PERIMETER'],
            'geometry_type' => ['nullable', 'string', 'in:POLYGON,MULTIPOLYGON,CIRCLE'],
            'administrative_unit_id' => ['nullable', 'uuid'],
            'disaster_event_id' => ['nullable', 'uuid'],
            'center_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'center_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_meters' => ['nullable', 'integer', 'min:50', 'max:500000'],
            'geometry_geojson' => ['nullable', 'array'],
            'severity_level' => ['nullable', 'string', 'in:ADVISORY,WARNING,HIGH,DANGER,CRITICAL'],
            'alert_on_entry' => ['nullable', 'boolean'],
            'alert_on_exit' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
