<?php

namespace App\Modules\Beneficiary\Resources;

use App\Core\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HouseholdResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isExternalPartner = $user && $user->hasRole('ROLE_EXTERNAL_PARTNER');
        $decryptPiiRequested = $request->boolean('decrypt_pii');
        $canDecrypt = !$isExternalPartner && $user && $user->can('decryptPii', $this->resource);

        $showCleartext = $decryptPiiRequested && $canDecrypt;

        if ($showCleartext) {
            AuditLog::log(
                'PII_DECRYPTION_ACCESSED',
                get_class($this->resource),
                $this->id,
                null,
                ['action' => 'UNMASKED_PII_VIEWED', 'household_code' => $this->household_code],
                $user,
                $this->administrative_unit_id
            );
        }

        return [
            'id' => $this->id,
            'household_code' => $this->household_code,
            'administrative_unit' => [
                'id' => $this->administrativeUnit?->id,
                'name_en' => $this->administrativeUnit?->name_en,
                'name_bn' => $this->administrativeUnit?->name_bn,
                'code' => $this->administrativeUnit?->code,
                'tier_level' => $this->administrativeUnit?->tier_level,
                'ancestry_path' => $this->administrativeUnit?->ancestry_path,
            ],
            'village_ward_name' => $isExternalPartner ? 'REDACTED' : $this->village_ward_name,
            'present_address' => $isExternalPartner ? 'REDACTED' : $this->present_address,
            'permanent_address' => $isExternalPartner ? 'REDACTED' : $this->permanent_address,
            'hoh_name_en' => $isExternalPartner ? 'ANONYMIZED' : $this->hoh_name_en,
            'hoh_name_bn' => $isExternalPartner ? 'গোপন' : $this->hoh_name_bn,
            'hoh_nid' => $isExternalPartner ? 'REDACTED' : ($showCleartext ? $this->getDecryptedNid() : $this->hoh_nid_masked),
            'hoh_nid_masked' => $isExternalPartner ? 'REDACTED' : $this->hoh_nid_masked,
            'is_nid_unmasked' => $showCleartext,
            'hoh_dob' => $isExternalPartner ? null : $this->hoh_dob?->format('Y-m-d'),
            'hoh_gender' => $this->hoh_gender,
            'hoh_mobile' => $isExternalPartner ? 'REDACTED' : ($showCleartext ? $this->getDecryptedMobile() : $this->hoh_mobile_masked),
            'hoh_mobile_masked' => $isExternalPartner ? 'REDACTED' : $this->hoh_mobile_masked,
            'hoh_occupation' => $isExternalPartner ? 'REDACTED' : $this->hoh_occupation,
            'monthly_income_bdt' => (float) $this->monthly_income_bdt,
            'income_category' => $this->income_category,
            'family_member_count' => (int) $this->family_member_count,
            'vulnerability' => [
                'score' => (float) $this->vulnerability_score,
                'is_female_headed' => (bool) $this->is_female_headed,
                'has_elderly' => (bool) $this->has_elderly,
                'has_disabled' => (bool) $this->has_disabled,
                'has_children_infants' => (bool) $this->has_children_infants,
                'has_pregnant_lactating' => (bool) $this->has_pregnant_lactating,
                'is_displaced' => (bool) $this->is_displaced,
                'other_vulnerabilities' => $this->other_vulnerabilities ?? [],
            ],
            'coordinates' => [
                'latitude' => $isExternalPartner ? null : ($this->latitude ? (float) $this->latitude : null),
                'longitude' => $isExternalPartner ? null : ($this->longitude ? (float) $this->longitude : null),
            ],
            'verification' => [
                'status' => $this->verification_status,
                'nid_verified' => (bool) $this->nid_verified,
                'address_verified' => (bool) $this->address_verified,
                'field_verified' => (bool) $this->field_verified,
            ],
            'photo_url' => $isExternalPartner ? null : $this->photo_url,
            'nid_document_url' => $isExternalPartner ? null : $this->nid_document_url,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
