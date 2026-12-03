<?php

namespace App\Modules\Reporting\Requests;

use App\Modules\Reporting\Models\ReportConfiguration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportConfigurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('saveConfiguration', ReportConfiguration::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'title_en' => ['required', 'string', 'max:200'],
            'title_bn' => ['required', 'string', 'max:250'],
            'description_en' => ['nullable', 'string', 'max:1500'],
            'description_bn' => ['nullable', 'string', 'max:1500'],
            'report_type' => ['required', 'string', Rule::in(ReportConfiguration::REPORT_TYPES)],
            'time_granularity' => ['nullable', 'string', Rule::in(ReportConfiguration::TIME_GRANULARITIES)],
            'selected_columns' => ['required', 'array', 'min:1', 'max:25'],
            'selected_columns.*' => ['required', 'string', 'max:80'],
            'filters' => ['nullable', 'array'],
            'group_by' => ['nullable', 'string', 'max:60'],
            'sort_by' => ['nullable', 'string', 'max:60'],
            'sort_dir' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'chart_type' => ['nullable', 'string', Rule::in(ReportConfiguration::CHART_TYPES)],
            'visibility' => ['nullable', 'string', Rule::in(ReportConfiguration::VISIBILITIES)],
        ];
    }
}
