<?php

namespace App\Core\Support;

/**
 * Neutralizes spreadsheet formula injection (CWE-1236) across CSV and XLSX exports.
 */
class SpreadsheetSanitizer
{
    /**
     * Prefix potentially executable spreadsheet formula values with an apostrophe.
     */
    public static function sanitizeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        if (preg_match('/^[\x00-\x20]*[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Sanitize every non-numeric value in an export row while keeping raw numbers intact.
     *
     * @param  array<int|string, mixed>  $fields
     * @return array<int|string, mixed>
     */
    public static function sanitizeRow(array $fields): array
    {
        return array_map(
            fn (mixed $field): mixed => (is_int($field) || is_float($field))
                ? $field
                : self::sanitizeCell($field),
            $fields
        );
    }
}
