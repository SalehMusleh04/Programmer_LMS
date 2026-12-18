<?php

namespace App\Services\Admin;

use App\Models\InstructorApplication;
use Illuminate\Support\Carbon;

class InstructorApplicationStatistics
{
    public function get(): array
    {
        $counts = InstructorApplication::query()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $today = Carbon::today('UTC');
        $start = $today->copy()->subDays(29);
        $submissions = InstructorApplication::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $today->copy()->addDay())
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'day');

        $trend = [];
        for ($offset = 0; $offset < 30; $offset++) {
            $day = $start->copy()->addDays($offset)->toDateString();
            $trend[] = ['date' => $day, 'count' => (int) ($submissions[$day] ?? 0)];
        }

        return [
            'total' => (int) $counts->sum(),
            'pending' => (int) ($counts['pending'] ?? 0),
            'approved' => (int) ($counts['approved'] ?? 0),
            'rejected' => (int) ($counts['rejected'] ?? 0),
            'submissions' => $trend,
        ];
    }
}
