<?php

namespace App\Modules\Gis\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportBoundariesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'dataset_code' => ['required', 'string', 'max:60'],
            'title_en' => ['nullable', 'string', 'max:180'],
            'title_bn' => ['nullable', 'string', 'max:220'],
            'publisher' => ['required', 'string', 'max:180'],
            'version' => ['required', 'string', 'max:60'],
            'publication_date' => ['nullable', 'date'],
            'crs' => ['nullable', 'string', 'max:40'],
            'license' => ['required', 'string', 'max:160'],
            'source_url' => ['nullable', 'url', 'max:500'],
            'tier_coverage' => ['nullable', 'string', 'max:120'],
            'allow_overlaps' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'feature_collection' => ['required', 'array'],
            'feature_collection.type' => ['required', 'in:FeatureCollection'],
            'feature_collection.features' => ['required', 'array', 'min:1'],
        ];
    }
}
