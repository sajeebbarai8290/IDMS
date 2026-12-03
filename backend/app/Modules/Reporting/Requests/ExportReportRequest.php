<?php

namespace App\Modules\Reporting\Requests;

use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Models\ReportConfiguration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('exportAnalytics', ReportExport::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'report_type' => ['required', 'string', Rule::in(ReportConfiguration::REPORT_TYPES)],
            'format' => ['required', 'string', Rule::in(ReportExport::FORMATS)],
            'report_configuration_id' => ['nullable', 'uuid'],
            'title_en' => ['nullable', 'string', 'max:200'],
            'title_bn' => ['nullable', 'string', 'max:250'],
            'selected_columns' => ['nullable', 'array', 'max:25'],
            'selected_columns.*' => ['string', 'max:80'],
            'filters' => ['nullable', 'array'],
            'async' => ['nullable', 'boolean'],
        ];
    }
}
