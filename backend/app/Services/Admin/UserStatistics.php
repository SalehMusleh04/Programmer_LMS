<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Support\Carbon;

class UserStatistics
{
    public function get(?string $role = null): array
    {
        $users = User::query()->when($role, fn ($query) => $query->where('role', $role));
        $counts = (clone $users)
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // The application stores dates in UTC. Include today and the previous 29 days.
        $today = Carbon::today('UTC');
        $start = $today->copy()->subDays(29);
        $registrations = $users
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $today->copy()->addDay())
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'day');

        $trend = [];
        for ($offset = 0; $offset < 30; $offset++) {
            $day = $start->copy()->addDays($offset)->toDateString();
            $trend[] = ['date' => $day, 'count' => (int) ($registrations[$day] ?? 0)];
        }

        return [
            'total' => (int) $counts->sum(),
            'active' => (int) ($counts['active'] ?? 0),
            'pending' => (int) ($counts['pending'] ?? 0),
            'banned' => (int) ($counts['banned'] ?? 0),
            'registrations' => $trend,
        ];
    }
}
