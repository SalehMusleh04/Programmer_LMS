<?php

namespace App\Services\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class CatalogStatistics
{
    public function get(Builder $query, array $counts): array
    {
        $today = Carbon::today('UTC');
        $start = $today->copy()->subDays(29);
        $days = $query->where('created_at', '>=', $start)
            ->where('created_at', '<', $today->copy()->addDay())
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'day');

        $trend = [];
        for ($offset = 0; $offset < 30; $offset++) {
            $date = $start->copy()->addDays($offset)->toDateString();
            $trend[] = ['date' => $date, 'count' => (int) ($days[$date] ?? 0)];
        }

        return ['total' => array_sum($counts), ...$counts, 'created' => $trend];
    }
}
