<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Support\Carbon;

class UserAnalyticsReport
{
    public function get(array $filters): array
    {
        $now = Carbon::today('UTC');
        $from = isset($filters['from']) ? Carbon::parse($filters['from'], 'UTC') : $now->copy()->subDays(29);
        $to = isset($filters['to']) ? Carbon::parse($filters['to'], 'UTC') : $now;
        $until = $to->copy()->addDay();
        $previousFrom = $from->copy()->subDays((int) $from->diffInDays($until));

        $users = User::query()->whereIn('role', ['student', 'instructor'])
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role));
        $current = (clone $users)->where('created_at', '>=', $from)->where('created_at', '<', $until);
        $status = (clone $current)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $previous = (clone $users)->where('created_at', '>=', $previousFrom)->where('created_at', '<', $from)->count();
        $periodExpression = match ($filters['group_by'] ?? 'day') {
            'week' => 'DATE_SUB(DATE(created_at), INTERVAL WEEKDAY(created_at) DAY)',
            'month' => "DATE_FORMAT(created_at, '%Y-%m-01')",
            default => 'DATE(created_at)',
        };
        $rows = $current->selectRaw($periodExpression." AS period, SUM(role = 'student') AS students, SUM(role = 'instructor') AS instructors, COUNT(*) AS total")
            ->groupByRaw($periodExpression)->orderBy('period')->get()
            ->map(fn ($row) => ['period' => $row->period, 'students' => (int) $row->students, 'instructors' => (int) $row->instructors, 'total' => (int) $row->total]);
        $total = (int) $rows->sum('total');

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'kpis' => [
                'total' => $total,
                'students' => (int) $rows->sum('students'),
                'instructors' => (int) $rows->sum('instructors'),
                'growth' => $previous > 0 ? round(($total - $previous) * 100 / $previous, 1) : null,
            ],
            'statuses' => $status,
            'rows' => $rows,
        ];
    }
}
