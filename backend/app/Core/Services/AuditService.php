<?php

namespace App\Core\Services;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Class AuditService
 *
 * Centralized, tamper-evident audit logging engine for IDMS.
 * Handles sanitization, enrichment (Keycloak sub, organization, jurisdiction,
 * correlation ID, change diff, severity, event type), and SHA-256 hash chaining.
 */
class AuditService
{
    public const EVENT_AUTH = 'AUTH';
    public const EVENT_CREATE = 'CREATE';
    public const EVENT_UPDATE = 'UPDATE';
    public const EVENT_DELETE = 'DELETE';
    public const EVENT_APPROVAL = 'APPROVAL';
    public const EVENT_VERIFICATION = 'VERIFICATION';
    public const EVENT_PII_ACCESS = 'PII_ACCESS';
    public const EVENT_RELIEF_DISTRIBUTION = 'RELIEF_DISTRIBUTION';
    public const EVENT_INVENTORY = 'INVENTORY';
    public const EVENT_RBAC = 'RBAC';
    public const EVENT_DOCUMENT_ACCESS = 'DOCUMENT_ACCESS';
    public const EVENT_CONFIGURATION = 'CONFIGURATION';
    public const EVENT_AUDIT_ACCESS = 'AUDIT_ACCESS';
    public const EVENT_EXPORT = 'EXPORT';
    public const EVENT_SECURITY = 'SECURITY';
    public const EVENT_SYSTEM = 'SYSTEM';

    public const EVENT_TYPES = [
        self::EVENT_AUTH,
        self::EVENT_CREATE,
        self::EVENT_UPDATE,
        self::EVENT_DELETE,
        self::EVENT_APPROVAL,
        self::EVENT_VERIFICATION,
        self::EVENT_PII_ACCESS,
        self::EVENT_RELIEF_DISTRIBUTION,
        self::EVENT_INVENTORY,
        self::EVENT_RBAC,
        self::EVENT_DOCUMENT_ACCESS,
        self::EVENT_CONFIGURATION,
        self::EVENT_AUDIT_ACCESS,
        self::EVENT_EXPORT,
        self::EVENT_SECURITY,
        self::EVENT_SYSTEM,
    ];

    public const SEVERITY_INFO = 'INFO';
    public const SEVERITY_LOW = 'LOW';
    public const SEVERITY_MEDIUM = 'MEDIUM';
    public const SEVERITY_HIGH = 'HIGH';
    public const SEVERITY_CRITICAL = 'CRITICAL';

    public const SEVERITIES = [
        self::SEVERITY_INFO,
        self::SEVERITY_LOW,
        self::SEVERITY_MEDIUM,
        self::SEVERITY_HIGH,
        self::SEVERITY_CRITICAL,
    ];

    public function __construct(
        protected AuditSanitizer $sanitizer
    ) {}

    /**
     * Record an immutable, sanitized, hash-chained audit event.
     *
     * @param array<string, mixed> $options Optional keys:
     *   module_code, event_type, severity, organization_id, keycloak_sub,
     *   correlation_id, changed_fields, summary, reason, metadata, ip_address, user_agent
     */
    public function record(
        string $actionName,
        string $auditableType,
        ?string $auditableId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?User $user = null,
        ?string $administrativeUnitId = null,
        array $options = []
    ): AuditLog {
        $currentUser = $user ?? Auth::user();
        $resolvedUserId = ($currentUser && $currentUser->exists) ? $currentUser->id : null;
        if ($resolvedUserId && !User::withTrashed()->whereKey($resolvedUserId)->exists()) {
            $resolvedUserId = null;
        }

        $resolvedUnitId = $administrativeUnitId ?? $currentUser?->administrative_unit_id;
        if ($resolvedUnitId && !AdministrativeUnit::whereKey($resolvedUnitId)->exists()) {
            $resolvedUnitId = null;
        }

        $resolvedOrgId = $options['organization_id'] ?? $currentUser?->organization_id;
        if ($resolvedOrgId && !$this->organizationExists($resolvedOrgId)) {
            $resolvedOrgId = null;
        }

        $keycloakSub = $options['keycloak_sub']
            ?? $currentUser?->keycloak_sub
            ?? $this->extractJwtClaim('sub');

        $cleanOld = $this->sanitizer->sanitizeArray($oldValues);
        $cleanNew = $this->sanitizer->sanitizeArray($newValues);
        $cleanMeta = $this->sanitizer->sanitizeArray($options['metadata'] ?? null);

        $moduleCode = $options['module_code'] ?? $this->inferModuleCode($actionName, $auditableType);
        $eventType = $options['event_type'] ?? $this->inferEventType($actionName, $moduleCode);
        $severity = strtoupper((string) ($options['severity'] ?? $this->inferSeverity($actionName, $eventType)));
        if (!in_array($severity, self::SEVERITIES, true)) {
            $severity = self::SEVERITY_INFO;
        }

        $changedFields = $options['changed_fields'] ?? $this->computeChangedFields($cleanOld, $cleanNew);
        $reason = $this->sanitizer->sanitizeString(
            $options['reason'] ?? $this->extractReason($cleanNew, $cleanMeta)
        );
        $summary = $this->sanitizer->sanitizeString(
            $options['summary'] ?? $this->buildSummary($actionName, $auditableType, $changedFields, $reason)
        );

        $correlationId = $options['correlation_id'] ?? $this->resolveCorrelationId();
        $ipAddress = $options['ip_address'] ?? $this->resolveIpAddress();
        $userAgent = $options['user_agent'] ?? $this->resolveUserAgent();

        // Store app-timezone second-level timestamp so SQLite and PostgreSQL reproduce identical canonical strings for hash verification
        $createdAt = now()->startOfSecond();
        $id = (string) Str::uuid();

        $hasHttpRequest = app()->bound('request') && (!app()->runningInConsole() || app()->runningUnitTests());
        $metaPayload = array_filter([
            'actor_role_code' => $currentUser?->role_code,
            'actor_email' => $currentUser?->email,
            'request_method' => $hasHttpRequest ? request()->method() : 'CLI',
            'request_path' => $hasHttpRequest ? '/' . ltrim((string) request()->path(), '/') : null,
            'extra' => $cleanMeta,
        ], fn ($v) => $v !== null);

        $attributes = [
            'id' => $id,
            'user_id' => $resolvedUserId,
            'keycloak_sub' => $keycloakSub,
            'action_name' => strtoupper(trim($actionName)),
            'module_code' => $moduleCode,
            'event_type' => $eventType,
            'severity' => $severity,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'administrative_unit_id' => $resolvedUnitId,
            'organization_id' => $resolvedOrgId,
            'old_values' => $cleanOld,
            'new_values' => $cleanNew,
            'changed_fields' => $changedFields,
            'summary' => $summary,
            'reason' => $reason,
            'metadata' => !empty($metaPayload) ? $metaPayload : null,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'correlation_id' => $correlationId,
            'created_at' => $createdAt,
        ];

        $enhancedColumnsAvailable = $this->hasEnhancedColumns();
        if (!$enhancedColumnsAvailable) {
            // Fallback for early tests/migrations before enhancement migration runs
            $attributes = array_intersect_key($attributes, array_flip([
                'id',
                'user_id',
                'action_name',
                'auditable_type',
                'auditable_id',
                'administrative_unit_id',
                'old_values',
                'new_values',
                'ip_address',
                'user_agent',
                'created_at',
            ]));

            return AuditLog::create($attributes);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($attributes) {
            $connection = \Illuminate\Support\Facades\DB::connection();
            if ($connection->getDriverName() === 'pgsql') {
                // Serialize audit chain appends across concurrent workers without table locks
                $connection->statement('SELECT pg_advisory_xact_lock(?)', [910202616]);
            }

            $latest = AuditLog::query()
                ->whereNotNull('checksum_sha256')
                ->orderByDesc('sequence_no')
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->first(['sequence_no', 'checksum_sha256']);

            $sequenceNo = ($latest?->sequence_no ?? 0) + 1;
            $previousChecksum = $latest?->checksum_sha256;

            $attributes['sequence_no'] = $sequenceNo;
            $attributes['previous_checksum_sha256'] = $previousChecksum;
            $attributes['checksum_sha256'] = $this->computeChecksum($attributes);

            return AuditLog::create($attributes);
        });
    }

    /**
     * Compute deterministic SHA-256 integrity checksum for an audit record.
     */
    public function computeChecksum(array $data): string
    {
        $tz = (string) config('app.timezone', 'Asia/Dhaka');
        $createdAtStr = $data['created_at'] instanceof \DateTimeInterface
            ? \Illuminate\Support\Carbon::instance($data['created_at'])->setTimezone($tz)->format('Y-m-d H:i:s')
            : \Illuminate\Support\Carbon::parse((string) $data['created_at'], $tz)->setTimezone($tz)->format('Y-m-d H:i:s');

        $canonical = [
            'id' => (string) ($data['id'] ?? ''),
            'sequence_no' => (int) ($data['sequence_no'] ?? 0),
            'previous_checksum_sha256' => (string) ($data['previous_checksum_sha256'] ?? ''),
            'user_id' => (string) ($data['user_id'] ?? ''),
            'keycloak_sub' => (string) ($data['keycloak_sub'] ?? ''),
            'action_name' => (string) ($data['action_name'] ?? ''),
            'module_code' => (string) ($data['module_code'] ?? ''),
            'event_type' => (string) ($data['event_type'] ?? ''),
            'severity' => (string) ($data['severity'] ?? ''),
            'auditable_type' => (string) ($data['auditable_type'] ?? ''),
            'auditable_id' => (string) ($data['auditable_id'] ?? ''),
            'administrative_unit_id' => (string) ($data['administrative_unit_id'] ?? ''),
            'organization_id' => (string) ($data['organization_id'] ?? ''),
            'old_values' => $this->normalizeJsonForHash($data['old_values'] ?? null),
            'new_values' => $this->normalizeJsonForHash($data['new_values'] ?? null),
            'changed_fields' => $this->normalizeJsonForHash($data['changed_fields'] ?? null),
            'ip_address' => (string) ($data['ip_address'] ?? ''),
            'correlation_id' => (string) ($data['correlation_id'] ?? ''),
            'created_at' => $createdAtStr,
        ];

        return hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Verify hash-chain integrity across stored audit log rows.
     */
    public function verifyChainIntegrity(int $limit = 500): array
    {
        $logs = AuditLog::query()
            ->whereNotNull('checksum_sha256')
            ->orderBy('sequence_no')
            ->orderBy('created_at')
            ->limit(max(1, min(5000, $limit)))
            ->get();

        $checked = 0;
        $valid = 0;
        $anomalies = [];
        $prevHash = null;

        foreach ($logs as $index => $log) {
            $checked++;
            $expected = $this->computeChecksum([
                'id' => $log->id,
                'sequence_no' => $log->sequence_no,
                'previous_checksum_sha256' => $log->previous_checksum_sha256,
                'user_id' => $log->user_id,
                'keycloak_sub' => $log->keycloak_sub,
                'action_name' => $log->action_name,
                'module_code' => $log->module_code,
                'event_type' => $log->event_type,
                'severity' => $log->severity,
                'auditable_type' => $log->auditable_type,
                'auditable_id' => $log->auditable_id,
                'administrative_unit_id' => $log->administrative_unit_id,
                'organization_id' => $log->organization_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'changed_fields' => $log->changed_fields,
                'ip_address' => $log->ip_address,
                'correlation_id' => $log->correlation_id,
                'created_at' => $log->created_at,
            ]);

            $hashMatches = hash_equals((string) $log->checksum_sha256, $expected);
            $chainMatches = $index === 0 || ($log->previous_checksum_sha256 === $prevHash);

            if ($hashMatches && $chainMatches) {
                $valid++;
            } else {
                $anomalies[] = [
                    'id' => $log->id,
                    'sequence_no' => $log->sequence_no,
                    'hash_matches' => $hashMatches,
                    'chain_matches' => $chainMatches,
                ];
            }

            $prevHash = $log->checksum_sha256;
        }

        return [
            'checked_count' => $checked,
            'valid_count' => $valid,
            'tampered_count' => count($anomalies),
            'is_intact' => count($anomalies) === 0,
            'anomalies' => array_slice($anomalies, 0, 25),
            'verified_at' => now()->toIso8601String(),
        ];
    }

    public function inferModuleCode(string $actionName, string $auditableType): string
    {
        $action = strtoupper($actionName);
        if (str_starts_with($action, 'USER_LOGIN') || str_starts_with($action, 'USER_LOGOUT') || str_starts_with($action, 'AUTH_')) {
            return 'auth';
        }
        if (str_starts_with($action, 'AUDIT_')) {
            return 'audit';
        }

        if (preg_match('/App\\\\Modules\\\\([^\\\\]+)\\\\/', $auditableType, $m)) {
            return match ($m[1]) {
                'Beneficiary' => 'beneficiary',
                'NidVerification' => 'nid',
                'Disaster' => 'disaster',
                'Relief' => 'relief',
                'Response' => 'response',
                'Project' => 'project',
                'Resource' => 'resource',
                'Warehouse' => 'warehouse',
                'DamageAssessment' => 'damage',
                'Volunteer' => 'volunteer',
                'Workflow' => 'workflow',
                'UserManagement' => 'user_management',
                'Notification' => 'notification',
                'Document' => 'document',
                'Reporting' => 'report',
                'Audit' => 'audit',
                default => Str::snake($m[1]),
            };
        }

        $base = strtolower(class_basename($auditableType));
        if (in_array($base, ['user', 'role', 'permission', 'organization', 'useradministrativescope'], true)) {
            return 'user_management';
        }
        if ($base === 'auditlog') {
            return 'audit';
        }

        return 'core';
    }

    public function inferEventType(string $actionName, string $moduleCode): string
    {
        $a = strtoupper($actionName);

        if (str_contains($a, 'PII_DECRYPT') || str_contains($a, 'UNMASKED_PII')) {
            return self::EVENT_PII_ACCESS;
        }
        if (str_starts_with($a, 'AUDIT_')) {
            return self::EVENT_AUDIT_ACCESS;
        }
        if (str_contains($a, 'LOGIN') || str_contains($a, 'LOGOUT') || str_starts_with($a, 'AUTH_')) {
            return self::EVENT_AUTH;
        }
        if (str_contains($a, 'SECURITY_') || str_contains($a, 'ACCESS_DENIED') || str_contains($a, 'LOCKED')) {
            return self::EVENT_SECURITY;
        }
        if (str_starts_with($a, 'DOCUMENT_SENSITIVE_') || str_contains($a, '_DOWNLOADED') || str_contains($a, '_PREVIEWED') || str_contains($a, 'SIGNED_URL')) {
            return $moduleCode === 'document' ? self::EVENT_DOCUMENT_ACCESS : self::EVENT_EXPORT;
        }
        if (str_contains($a, 'EXPORT')) {
            return self::EVENT_EXPORT;
        }
        if (str_starts_with($a, 'ROLE_') || str_contains($a, 'PERMISSION') || str_contains($a, 'SCOPE_ASSIGN') || str_contains($a, 'SCOPE_REVOK') || str_contains($a, 'USER_ROLES')) {
            return self::EVENT_RBAC;
        }
        if (str_starts_with($a, 'NID_') || str_contains($a, 'VERIF')) {
            return self::EVENT_VERIFICATION;
        }
        if (str_contains($a, 'APPROV') || str_contains($a, 'REJECT') || str_contains($a, 'SANCTION') || str_contains($a, 'CERTIF') || str_contains($a, 'RETURN_CORRECTION')) {
            return self::EVENT_APPROVAL;
        }
        if (str_contains($a, 'DISTRIBUTION') || str_contains($a, 'VOUCHER') || str_contains($a, 'ALLOCATION') || str_contains($a, 'REQUISITION')) {
            return self::EVENT_RELIEF_DISTRIBUTION;
        }
        if (str_contains($a, 'STOCK_') || str_contains($a, 'WAREHOUSE_') || str_contains($a, 'RECEIPT')) {
            return self::EVENT_INVENTORY;
        }
        if (str_contains($a, 'CATEGORY_') || str_contains($a, 'TEMPLATE_') || str_contains($a, 'ALERT_RULE') || str_contains($a, 'DEFINITION') || str_contains($a, 'CONFIGURATION') || str_contains($a, 'PREFERENCE')) {
            return self::EVENT_CONFIGURATION;
        }
        if (str_contains($a, 'DELET') || str_contains($a, 'ARCHIV') || str_contains($a, 'VOID') || str_contains($a, 'REVOK') || str_contains($a, 'CANCEL')) {
            return self::EVENT_DELETE;
        }
        if (str_contains($a, 'CREAT') || str_contains($a, 'REGISTER') || str_contains($a, 'UPLOAD') || str_contains($a, 'INITIAT') || str_contains($a, 'ISSUE')) {
            return self::EVENT_CREATE;
        }
        if (str_contains($a, 'UPDAT') || str_contains($a, 'MODIF') || str_contains($a, 'SYNC') || str_contains($a, 'STATUS')) {
            return self::EVENT_UPDATE;
        }

        return self::EVENT_SYSTEM;
    }

    public function inferSeverity(string $actionName, string $eventType): string
    {
        $a = strtoupper($actionName);

        if (
            str_contains($a, 'ROLE_PERMISSIONS_UPDATED')
            || str_contains($a, 'SECURITY_')
            || str_contains($a, 'EMERGENCY_DECLAR')
            || str_contains($a, 'WRITEOFF')
            || str_contains($a, 'INTEGRITY_FAILED')
        ) {
            return self::SEVERITY_CRITICAL;
        }

        if (
            $eventType === self::EVENT_PII_ACCESS
            || $eventType === self::EVENT_SECURITY
            || str_starts_with($a, 'DOCUMENT_SENSITIVE_')
            || str_contains($a, 'OVERRIDE')
            || str_contains($a, 'MANUAL_REVIEW')
            || str_contains($a, 'USER_STATUS')
            || str_contains($a, 'USER_ROLES')
            || str_contains($a, 'USER_DELETED')
            || str_contains($a, 'ROLE_CREATED')
            || str_contains($a, 'ROLE_UPDATED')
            || str_contains($a, 'ROLE_DELETED')
            || str_contains($a, 'REJECT')
            || str_contains($a, 'VOID')
            || str_contains($a, 'AUDIT_LOG_EXPORTED')
        ) {
            return self::SEVERITY_HIGH;
        }

        if (in_array($eventType, [
            self::EVENT_APPROVAL,
            self::EVENT_RBAC,
            self::EVENT_DELETE,
            self::EVENT_CONFIGURATION,
            self::EVENT_EXPORT,
            self::EVENT_VERIFICATION,
            self::EVENT_INVENTORY,
            self::EVENT_RELIEF_DISTRIBUTION,
            self::EVENT_CREATE,
            self::EVENT_UPDATE,
            self::EVENT_AUTH,
        ], true)) {
            return self::SEVERITY_MEDIUM;
        }

        return self::SEVERITY_INFO;
    }

    /**
     * @return list<string>|null
     */
    public function computeChangedFields(?array $oldValues, ?array $newValues): ?array
    {
        if ($oldValues === null && $newValues === null) {
            return null;
        }

        $old = $oldValues ?? [];
        $new = $newValues ?? [];

        if ($old === [] && $new !== []) {
            return array_values(array_map('strval', array_keys($new)));
        }

        if ($new === [] && $old !== []) {
            return array_values(array_map('strval', array_keys($old)));
        }

        $changed = [];
        $allKeys = array_unique(array_merge(array_keys($old), array_keys($new)));
        foreach ($allKeys as $key) {
            $oldExists = array_key_exists($key, $old);
            $newExists = array_key_exists($key, $new);
            if (!$oldExists || !$newExists || $old[$key] !== $new[$key]) {
                $changed[] = (string) $key;
            }
        }

        return !empty($changed) ? $changed : null;
    }

    protected function buildSummary(
        string $actionName,
        string $auditableType,
        ?array $changedFields,
        ?string $reason
    ): string {
        $entity = class_basename($auditableType);
        $base = "{$actionName} on {$entity}";

        if (!empty($changedFields)) {
            $preview = implode(', ', array_slice($changedFields, 0, 6));
            if (count($changedFields) > 6) {
                $preview .= ' (+' . (count($changedFields) - 6) . ' more)';
            }
            $base .= " [fields: {$preview}]";
        }

        if ($reason) {
            $base .= " — Reason: {$reason}";
        }

        return $base;
    }

    protected function extractReason(?array $newValues, ?array $metadata): ?string
    {
        foreach (['reason', 'override_reason', 'rejection_reason', 'status_reason', 'remarks', 'notes'] as $key) {
            $val = $newValues[$key] ?? $metadata[$key] ?? null;
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }

        return null;
    }

    protected function resolveCorrelationId(): ?string
    {
        if (app()->bound('request')) {
            $req = request();
            $cid = $req->attributes->get('correlation_id') ?? $req->header('X-Correlation-ID');
            if (is_string($cid) && $cid !== '') {
                return mb_substr($cid, 0, 100);
            }
        }

        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return 'cli-' . substr((string) Str::uuid(), 0, 12);
        }

        return null;
    }

    protected function resolveIpAddress(): ?string
    {
        if (app()->bound('request')) {
            $ip = request()->ip();
            if ($ip !== null) {
                return $ip;
            }
        }

        return app()->runningInConsole() ? '127.0.0.1' : null;
    }

    protected function resolveUserAgent(): ?string
    {
        if (app()->bound('request')) {
            $ua = request()->userAgent();
            if ($ua) {
                return mb_substr($ua, 0, 500);
            }
        }

        return (app()->runningInConsole() && !app()->runningUnitTests()) ? 'Laravel Console' : null;
    }

    protected function extractJwtClaim(string $key): ?string
    {
        if (!app()->bound('request')) {
            return null;
        }

        $claims = request()->attributes->get('jwt_claims', []);
        $val = $claims[$key] ?? null;

        return is_string($val) ? $val : null;
    }

    protected function organizationExists(string $orgId): bool
    {
        try {
            $table = (new Organization())->getTable();
            if (!Schema::hasTable($table)) {
                return false;
            }
            return Organization::withTrashed()->whereKey($orgId)->exists();
        } catch (Throwable) {
            return false;
        }
    }

    protected function hasEnhancedColumns(): bool
    {
        try {
            $table = (new AuditLog())->getTable();
            return Schema::hasColumn($table, 'checksum_sha256')
                && Schema::hasColumn($table, 'module_code')
                && Schema::hasColumn($table, 'correlation_id');
        } catch (Throwable) {
            return false;
        }
    }

    protected function normalizeJsonForHash(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn ($item) => $this->normalizeJsonForHash($item), $value);
        }

        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = $this->normalizeJsonForHash($v);
        }

        return $value;
    }
}
