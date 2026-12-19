<?php

namespace App\Services\Admin;

class CsvCellSanitizer
{
    public static function text(string $value): string
    {
        // Flatten control characters and neutralize spreadsheet formula prefixes.
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        if (preg_match('/^[\s\p{Z}\p{Cf}]*[=+@\-＝＋＠－]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
