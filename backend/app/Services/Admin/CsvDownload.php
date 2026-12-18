<?php

namespace App\Services\Admin;

use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvDownload
{
    public static function stream(string $filename, array $columns, iterable $records, callable $row): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $records, $row) {
            $output = fopen('php://output', 'w');

            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, $columns, ',', '"', '');

                foreach ($records as $record) {
                    $cells = array_map(fn ($value) => is_string($value) ? CsvCellSanitizer::text($value) : $value, $row($record));
                    fputcsv($output, $cells, ',', '"', '');
                }
            } finally {
                fclose($output);
            }
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
