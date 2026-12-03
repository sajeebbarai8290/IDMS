<?php

namespace App\Modules\Gis\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MeasureGeometryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'from_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'to_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'to_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'geometry' => ['required_without:from_lat', 'array'],
            'geometry.type' => ['required_with:geometry', 'string', 'in:Point,LineString,Polygon,MultiPoint,MultiLineString,MultiPolygon'],
            'geometry.coordinates' => ['required_with:geometry', 'array'],
        ];
    }
}
