<?php

namespace App\Modules\Ai\Requests;

use App\Modules\Ai\Models\AiGeneratedReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateAiReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'report_type' => ['required', 'string', Rule::in(AiGeneratedReport::REPORT_TYPES)],
            'language' => ['nullable', 'string', Rule::in(AiGeneratedReport::LANGUAGES)],
            'title_en' => ['nullable', 'string', 'max:250'],
            'title_bn' => ['nullable', 'string', 'max:300'],
            'is_async' => ['nullable', 'boolean'],
            'filters' => ['nullable', 'array'],
        ];
    }
}
