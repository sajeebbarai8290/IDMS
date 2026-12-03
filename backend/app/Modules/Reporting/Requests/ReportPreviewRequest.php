<?php

namespace App\Modules\Reporting\Requests;

use App\Modules\Reporting\Models\ReportConfiguration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAnalytics', ReportConfiguration::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'report_type' => ['required', 'string', Rule::in(ReportConfiguration::REPORT_TYPES)],
            'selected_columns' => ['nullable', 'array', 'max:25'],
            'selected_columns.*' => ['string', 'max:80'],
            'filters' => ['nullable', 'array'],
            'time_granularity' => ['nullable', 'string', Rule::in(ReportConfiguration::TIME_GRANULARITIES)],
            'group_by' => ['nullable', 'string', 'max:60'],
            'sort_by' => ['nullable', 'string', 'max:60'],
            'sort_dir' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
