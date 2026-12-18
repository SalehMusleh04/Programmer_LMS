<?php

namespace App\Services\Admin;

use Symfony\Component\HttpFoundation\StreamedResponse;

class UserCsvExport
{
    public function __construct(private readonly UserQuery $userQuery) {}

    public function download(array $filters, string $filename = 'athar-users.csv'): StreamedResponse
    {
        $users = $this->userQuery->filtered($filters)
            ->select(['id', 'name', 'role', 'status', 'created_at'])
            ->lazyByIdDesc(500);

        return CsvDownload::stream($filename, ['ID', 'Name', 'Role', 'Status', 'Joined Date (UTC)'], $users,
            fn ($user) => [$user->id, $user->name, $user->role, $user->status, $user->created_at?->toDateString()]);
    }
}
