<?php

namespace App\Modules\Audit\Requests;

use App\Core\Models\AuditLog;
use App\Core\Services\AuditService;
use App\Modules\Audit\Services\AuditReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('export', AuditLog::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'format' => ['required', 'string', Rule::in(['CSV', 'XLSX', 'PDF', 'csv', 'xlsx', 'pdf'])],
            'report_type' => ['nullable', 'string', Rule::in(AuditReportService::REPORT_TYPES)],
            'user_id' => ['nullable', 'uuid'],
            'module_code' => ['nullable', 'string', 'max:100'],
            'action_name' => ['nullable', 'string', 'max:100'],
            'event_type' => ['nullable', 'string', Rule::in(AuditService::EVENT_TYPES)],
            'severity' => ['nullable', 'string', Rule::in(AuditService::SEVERITIES)],
            'organization_id' => ['nullable', 'uuid'],
            'administrative_unit_id' => ['nullable', 'uuid'],
            'correlation_id' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:150'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ];
    }
}
