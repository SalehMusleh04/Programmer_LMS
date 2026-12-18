<?php

namespace App\Services\Admin;

use Symfony\Component\HttpFoundation\StreamedResponse;

class UserCsvExport
{
    public function __construct(private readonly UserQuery $userQuery) {}

    public function download(array $filters): StreamedResponse
    {
        return response()->streamDownload(function () use ($filters) {
            $output = fopen('php://output', 'w');

            try {
                // UTF-8 BOM helps Excel display non-Latin names.
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['ID', 'Name', 'Role', 'Status', 'Joined Date (UTC)'], ',', '"', '');

                $users = $this->userQuery->filtered($filters)
                    ->select(['id', 'name', 'role', 'status', 'created_at'])
                    ->lazyByIdDesc(500);

                foreach ($users as $user) {
                    fputcsv($output, [
                        $user->id,
                        $this->safeText($user->name),
                        $this->safeText($user->role),
                        $this->safeText($user->status),
                        $user->created_at?->toDateString(),
                    ], ',', '"', '');
                }
            } finally {
                fclose($output);
            }
        }, 'athar-users.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function safeText(string $value): string
    {
        // Flatten control characters and neutralize spreadsheet formula prefixes.
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        if (preg_match('/^[\s\p{Z}\p{Cf}]*[=+@\-＝＋＠－]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
