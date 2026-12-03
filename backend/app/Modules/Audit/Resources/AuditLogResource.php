<?php

namespace App\Modules\Audit\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sequence_no' => $this->sequence_no,
            'action_name' => $this->action_name,
            'module_code' => $this->module_code,
            'event_type' => $this->event_type,
            'severity' => $this->severity ?? 'INFO',
            'auditable_type' => $this->auditable_type,
            'auditable_model' => class_basename((string) $this->auditable_type),
            'auditable_id' => $this->auditable_id,
            'keycloak_sub' => $this->keycloak_sub,
            'user' => $this->user ? [
                'id' => $this->user->id,
                'full_name_en' => $this->user->full_name_en,
                'full_name_bn' => $this->user->full_name_bn,
                'email' => $this->user->email,
                'role_code' => $this->user->role_code,
                'designation' => $this->user->designation,
            ] : null,
            'administrative_unit' => $this->administrativeUnit ? [
                'id' => $this->administrativeUnit->id,
                'code' => $this->administrativeUnit->code,
                'name_en' => $this->administrativeUnit->name_en,
                'name_bn' => $this->administrativeUnit->name_bn,
                'tier_level' => $this->administrativeUnit->tier_level,
                'ancestry_path' => $this->administrativeUnit->ancestry_path,
            ] : null,
            'organization' => $this->organization ? [
                'id' => $this->organization->id,
                'org_code' => $this->organization->org_code,
                'name_en' => $this->organization->name_en,
                'name_bn' => $this->organization->name_bn,
                'org_type' => $this->organization->org_type,
            ] : null,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'changed_fields' => $this->changed_fields ?? [],
            'summary' => $this->summary,
            'reason' => $this->reason,
            'metadata' => $this->metadata,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'correlation_id' => $this->correlation_id,
            'previous_checksum_sha256' => $this->previous_checksum_sha256,
            'checksum_sha256' => $this->checksum_sha256,
            'created_at' => $this->created_at?->copy()->setTimezone((string) config('app.timezone', 'Asia/Dhaka'))->toIso8601String(),
        ];
    }
}
