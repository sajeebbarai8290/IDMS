<?php

namespace App\Modules\Audit\Requests;

use App\Core\Models\AuditLog;
use App\Core\Services\AuditService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditLogFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', AuditLog::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'uuid'],
            'keycloak_sub' => ['nullable', 'string', 'max:150'],
            'module_code' => ['nullable', 'string', 'max:100'],
            'action_name' => ['nullable', 'string', 'max:100'],
            'event_type' => ['nullable', 'string', Rule::in(AuditService::EVENT_TYPES)],
            'severity' => ['nullable', 'string', Rule::in(AuditService::SEVERITIES)],
            'organization_id' => ['nullable', 'uuid'],
            'administrative_unit_id' => ['nullable', 'uuid'],
            'auditable_type' => ['nullable', 'string', 'max:150'],
            'auditable_id' => ['nullable', 'uuid'],
            'correlation_id' => ['nullable', 'string', 'max:100'],
            'ip_address' => ['nullable', 'string', 'max:45'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:150'],
            'sort_by' => ['nullable', 'string', Rule::in(['created_at', 'sequence_no', 'severity', 'module_code', 'action_name'])],
            'sort_dir' => ['nullable', 'string', Rule::in(['asc', 'desc', 'ASC', 'DESC'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
