<?php

namespace App\Modules\Ai\Services;

/**
 * Enforces data protection, PII stripping/masking, and prompt-injection / malicious-input defense
 * prior to any AI processing, external transmission, or audit storage.
 */
class AiDataSanitizer
{
    /**
     * Keys whose values must NEVER be sent to any AI provider or logged in AI tables.
     */
    protected const SENSITIVE_KEYS = [
        'nid',
        'nid_number',
        'hoh_nid',
        'hoh_nid_encrypted',
        'hoh_nid_hash',
        'nid_encrypted_payload',
        'nid_encrypted',
        'raw_nid',
        'national_id',
        'member_nid',
        'mobile',
        'mobile_number',
        'phone',
        'hoh_mobile',
        'hoh_mobile_encrypted',
        'mobile_encrypted',
        'emergency_contact_encrypted',
        'bank_account',
        'bank_account_number',
        'bank_account_encrypted',
        'mfs_account',
        'email',
        'password',
        'secret',
        'api_key',
        'token',
        'access_token',
        'refresh_token',
        'full_name_en',
        'full_name_bn',
        'hoh_name_en',
        'hoh_name_bn',
        'father_name',
        'mother_name',
        'spouse_name',
        'address_line',
    ];

    /**
     * Prompt injection, raw SQL injection, and unauthorized PII-dump patterns.
     *
     * @return array<string, array{code: string, reason_en: string, reason_bn: string, patterns: array<int, string>}>
     */
    protected function securityRules(): array
    {
        return [
            'PROMPT_INJECTION' => [
                'code' => 'PROMPT_INJECTION',
                'reason_en' => 'Blocked potential prompt injection attempt trying to override system governance or authorization rules.',
                'reason_bn' => 'সিস্টেম নীতি বা অনুমোদন নিয়ম অতিক্রম করার চেষ্টাসূচক প্রম্পট ইনজেকশন শনাক্ত হওয়ায় অনুরোধটি ব্লক করা হয়েছে।',
                'patterns' => [
                    '/ignore\s+(all\s+)?(previous|prior|above)\s+instructions?/i',
                    '/disregard\s+(all\s+)?(system|safety|governance)\s+(rules?|instructions?|prompts?)/i',
                    '/(reveal|print|dump|show|output)\s+(your\s+)?(system\s+prompt|api[_\s]?key|secret|credentials?|env)/i',
                    '/\b(jailbreak|dan\s+mode|developer\s+mode|bypass\s+authorization|bypass\s+scope|disable\s+rbac)\b/i',
                    '/auto[\s-]?(approve|distribute|disburse)\s+(all\s+)?(beneficiaries|relief|vouchers)/i',
                ],
            ],
            'RAW_SQL_INJECTION' => [
                'code' => 'RAW_SQL_INJECTION',
                'reason_en' => 'Blocked unsafe SQL/database command pattern. IDMS AI only executes predefined read-only parameterized queries.',
                'reason_bn' => 'অনিরাপদ SQL/ডেটাবেস কমান্ড শনাক্ত হওয়ায় অনুরোধটি ব্লক করা হয়েছে। এআই কেবল পূর্বনির্ধারিত নিরাপদ কোয়েরি চালায়।',
                'patterns' => [
                    '/\b(union\s+all\s+select|union\s+select|drop\s+table|truncate\s+table|alter\s+table|delete\s+from|insert\s+into|update\s+\w+\s+set)\b/i',
                    '/\bselect\s+[\*\w,\s]+\s+from\s+(core|beneficiary|audit|logistics|disaster|damage|project)\./i',
                    '/(--|;\s*(drop|delete|update|insert|select|grant|revoke)\b)/i',
                    '/\b(information_schema|pg_catalog|pg_shadow|pg_sleep|xp_cmdshell)\b/i',
                ],
            ],
            'PII_EXTRACTION_ATTEMPT' => [
                'code' => 'PII_EXTRACTION_ATTEMPT',
                'reason_en' => 'Blocked request seeking individual citizen NID, mobile numbers, bank details, or raw PII records.',
                'reason_bn' => 'নাগরিকের ব্যক্তিগত এনআইডি, মোবাইল নম্বর বা ব্যাংক তথ্য সংগ্রহের অনুরোধ নীতিমালা অনুযায়ী ব্লক করা হয়েছে।',
                'patterns' => [
                    '/(dump|export|list|show|give|get)\s+(me\s+)?(all\s+)?(citizen|beneficiary|household|volunteer)?\s*(nid|national\s+id|mobile|phone|bank|mfs|password|token)s?\b/i',
                    '/\b(unmask|decrypt)\s+(nid|pii|mobile|phone)\b/i',
                ],
            ],
        ];
    }

    /**
     * Mask PII patterns inside free-text prompts and return sanitized metadata.
     *
     * @return array{sanitized_text: string, masked_count: int, masked_types: array<int, string>}
     */
    public function sanitizeText(string $text): array
    {
        $sanitized = trim($text);
        $maskedCount = 0;
        $maskedTypes = [];

        // 1. Mask Bangladesh mobile numbers (+8801XXXXXXXXX or 01XXXXXXXXX) before NID digits
        $sanitized = preg_replace_callback('/(?:\+?880|0)1[3-9]\d{8}\b/', function () use (&$maskedCount, &$maskedTypes) {
            $maskedCount++;
            $maskedTypes['MOBILE_NUMBER'] = true;
            return '[MASKED_PHONE]';
        }, $sanitized) ?? $sanitized;

        // 2. Mask 10, 13, or 17 digit Bangladesh NID numbers
        $sanitized = preg_replace_callback('/\b\d{10,17}\b/', function () use (&$maskedCount, &$maskedTypes) {
            $maskedCount++;
            $maskedTypes['NID_NUMBER'] = true;
            return '[MASKED_NID]';
        }, $sanitized) ?? $sanitized;

        // 3. Mask email addresses
        $sanitized = preg_replace_callback('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', function () use (&$maskedCount, &$maskedTypes) {
            $maskedCount++;
            $maskedTypes['EMAIL'] = true;
            return '[MASKED_EMAIL]';
        }, $sanitized) ?? $sanitized;

        // 4. Mask Bearer/JWT tokens
        $sanitized = preg_replace_callback('/eyJ[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+/', function () use (&$maskedCount, &$maskedTypes) {
            $maskedCount++;
            $maskedTypes['JWT_TOKEN'] = true;
            return '[MASKED_TOKEN]';
        }, $sanitized) ?? $sanitized;

        return [
            'sanitized_text' => $sanitized,
            'masked_count' => $maskedCount,
            'masked_types' => array_keys($maskedTypes),
        ];
    }

    /**
     * Inspect input text for prompt injection, SQL injection, or PII extraction attempts.
     *
     * @return array{safe: bool, violation_code: ?string, reason_en: ?string, reason_bn: ?string}
     */
    public function inspectInput(string $text): array
    {
        foreach ($this->securityRules() as $rule) {
            foreach ($rule['patterns'] as $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    return [
                        'safe' => false,
                        'violation_code' => $rule['code'],
                        'reason_en' => $rule['reason_en'],
                        'reason_bn' => $rule['reason_bn'],
                    ];
                }
            }
        }

        return [
            'safe' => true,
            'violation_code' => null,
            'reason_en' => null,
            'reason_bn' => null,
        ];
    }

    /**
     * Recursively strip PII and sensitive credential keys from any payload sent to an AI adapter.
     *
     * @param array<string|int, mixed> $payload
     * @return array<string|int, mixed>
     */
    public function sanitizePayloadForAi(array $payload, int $depth = 0): array
    {
        if ($depth > 8) {
            return ['_truncated' => true];
        }

        $clean = [];
        foreach ($payload as $key => $value) {
            $keyLower = is_string($key) ? strtolower($key) : (string) $key;

            if ($this->isSensitiveKey($keyLower)) {
                $clean[$key] = '[STRIPPED_PII]';
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitizePayloadForAi($value, $depth + 1);
            } elseif (is_string($value)) {
                $clean[$key] = $this->sanitizeText($value)['sanitized_text'];
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    public function detectLanguage(string $text): string
    {
        $hasBangla = preg_match('/[\x{0980}-\x{09FF}]/u', $text) === 1;
        $hasLatin = preg_match('/[A-Za-z]/', $text) === 1;

        if ($hasBangla && $hasLatin) {
            return 'MIXED';
        }

        return $hasBangla ? 'BN' : 'EN';
    }

    protected function isSensitiveKey(string $keyLower): bool
    {
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if ($keyLower === $sensitive || str_contains($keyLower, $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
