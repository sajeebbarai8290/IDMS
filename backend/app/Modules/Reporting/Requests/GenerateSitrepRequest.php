<?php

namespace App\Modules\Reporting\Requests;

use App\Modules\Reporting\Models\SituationReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateSitrepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('generateSitrep', SituationReport::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'period_type' => ['nullable', 'string', Rule::in(SituationReport::PERIOD_TYPES)],
            'report_date' => ['nullable', 'date'],
            'disaster_event_id' => ['nullable', 'uuid'],
            'administrative_unit_id' => ['nullable', 'uuid'],
            'organization_id' => ['nullable', 'uuid'],
            'title_en' => ['nullable', 'string', 'max:220'],
            'title_bn' => ['nullable', 'string', 'max:260'],
            'publish' => ['nullable', 'boolean'],
        ];
    }
}
