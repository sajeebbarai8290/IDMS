<?php

namespace App\Core\Models;

use App\Core\Services\AuditService;
use App\Core\Traits\HasJurisdictionScope;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Class AuditLog
 *
 * Append-only, tamper-evident ledger of system activities, state mutations,
 * administrative decisions, security events, and PII accesses.
 *
 * @package App\Core\Models
 */
class AuditLog extends Model
{
    use HasUuids, HasJurisdictionScope;

    protected $table = 'audit.audit_logs';

    public function getTable(): string
    {
        return $this->getConnection()->getDriverName() === 'pgsql' ? 'audit.audit_logs' : 'audit_logs';
    }

    public $timestamps = false;
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'user_id',
        'keycloak_sub',
        'action_name',
        'module_code',
        'event_type',
        'severity',
        'auditable_type',
        'auditable_id',
        'administrative_unit_id',
        'organization_id',
        'old_values',
        'new_values',
        'changed_fields',
        'summary',
        'reason',
        'metadata',
        'ip_address',
        'user_agent',
        'correlation_id',
        'sequence_no',
        'previous_checksum_sha256',
        'checksum_sha256',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'changed_fields' => 'array',
            'metadata' => 'array',
            'sequence_no' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Audit logs are immutable and cannot be modified.');
        });

        static::deleting(function () {
            throw new LogicException('Audit logs are append-only and cannot be deleted.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function administrativeUnit(): BelongsTo
    {
        return $this->belongsTo(AdministrativeUnit::class, 'administrative_unit_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * Backward-compatible static helper delegating to centralized AuditService.
     *
     * @param array<string, mixed> $options
     */
    public static function log(
        string $actionName,
        string $auditableType,
        ?string $auditableId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?User $user = null,
        ?string $administrativeUnitId = null,
        array $options = []
    ): self {
        return app(AuditService::class)->record(
            $actionName,
            $auditableType,
            $auditableId,
            $oldValues,
            $newValues,
            $user,
            $administrativeUnitId,
            $options
        );
    }
}
