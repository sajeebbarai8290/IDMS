<?php

namespace App\Core\Services;

/**
 * Class AuditSanitizer
 *
 * Sanitizes audit log payloads so plaintext passwords, tokens, secrets,
 * encrypted blobs, or unmasked citizen NID/bank credentials are never stored.
 */
class AuditSanitizer
{
    /**
     * Keys whose values must always be completely redacted.
     */
    protected const REDACTED_KEY_PATTERNS = [
        'password',
        'password_confirmation',
        'current_password',
        'passphrase',
        'secret',
        'client_secret',
        'api_key',
        'private_key',
        'hmac_key',
        'encryption_key',
        'access_token',
        'refresh_token',
        'id_token',
        'bearer_token',
        'authorization',
        'cookie',
        'session_token',
        'otp',
        'pin',
        'nid_encrypted_payload',
        'hoh_nid_encrypted',
        'hoh_mobile_encrypted',
        'nid_encrypted',
        'mobile_encrypted',
        'bank_account_encrypted',
        'emergency_contact_encrypted',
    ];

    /**
     * Keys containing NID values that must be masked to last-4 digits if raw.
     */
    protected const NID_KEYS = [
        'nid',
        'nid_number',
        'hoh_nid',
        'raw_nid',
        'national_id',
        'national_id_number',
        'member_nid',
    ];

    /**
     * Keys containing sensitive financial/contact numbers to mask if raw.
     */
    protected const MASKED_ACCOUNT_KEYS = [
        'bank_account',
        'bank_account_number',
        'mfs_account',
        'account_number',
    ];

    public function sanitizeArray(?array $payload, int $depth = 0): ?array
    {
        if ($payload === null) {
            return null;
        }

        if ($depth > 6) {
            return ['_truncated' => true];
        }

        $sanitized = [];

        foreach ($payload as $key => $value) {
            $keyStr = is_string($key) ? strtolower($key) : (string) $key;

            if ($this->shouldRedactKey($keyStr)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if ($this->isNidKey($keyStr) && is_scalar($value)) {
                $sanitized[$key] = $this->maskNid((string) $value);
                continue;
            }

            if ($this->isAccountKey($keyStr) && is_scalar($value)) {
                $sanitized[$key] = $this->maskTrailing((string) $value, 4);
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeArray($value, $depth + 1);
            } elseif (is_string($value)) {
                $sanitized[$key] = $this->sanitizeString($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    public function sanitizeString(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        // Redact JWTs or Bearer tokens if accidentally present in free-text fields
        $cleaned = preg_replace(
            '/Bearer\s+[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+/i',
            'Bearer [REDACTED]',
            $text
        );
        $cleaned = preg_replace(
            '/\beyJ[A-Za-z0-9\-_]{10,}\.[A-Za-z0-9\-_]{10,}\.[A-Za-z0-9\-_]{10,}\b/',
            '[REDACTED_JWT]',
            (string) $cleaned
        );

        // Mask raw 10, 13, or 17 digit NID patterns if preceded by NID context
        $cleaned = preg_replace_callback(
            '/\b(nid|national\s*id)\s*[:=#]?\s*(\d{10}|\d{13}|\d{17})\b/i',
            fn (array $m) => $m[1] . ': ' . $this->maskNid($m[2]),
            (string) $cleaned
        );

        return mb_substr((string) $cleaned, 0, 2000);
    }

    public function maskNid(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        // Preserve already masked strings like "**********1234" or "XXXX1234"
        if (str_contains($trimmed, '*') || str_contains(strtoupper($trimmed), 'XXXX')) {
            return $trimmed;
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        if (strlen($digits) >= 6) {
            return str_repeat('*', max(4, strlen($digits) - 4)) . substr($digits, -4);
        }

        return '[MASKED_NID]';
    }

    protected function maskTrailing(string $raw, int $visibleDigits = 4): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || str_contains($trimmed, '*') || str_contains(strtoupper($trimmed), 'XXXX')) {
            return $trimmed;
        }

        $len = strlen($trimmed);
        if ($len <= $visibleDigits) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - $visibleDigits) . substr($trimmed, -$visibleDigits);
    }

    protected function shouldRedactKey(string $key): bool
    {
        if (in_array($key, self::REDACTED_KEY_PATTERNS, true)) {
            return true;
        }

        foreach (['password', 'secret', 'private_key', '_encrypted', 'access_token', 'refresh_token', 'id_token'] as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function isNidKey(string $key): bool
    {
        if ($key === 'nid_hash' || $key === 'nid_masked' || $key === 'hoh_nid_hash' || $key === 'hoh_nid_masked' || $key === 'nid_verified') {
            return false;
        }

        return in_array($key, self::NID_KEYS, true);
    }

    protected function isAccountKey(string $key): bool
    {
        return in_array($key, self::MASKED_ACCOUNT_KEYS, true);
    }
}
