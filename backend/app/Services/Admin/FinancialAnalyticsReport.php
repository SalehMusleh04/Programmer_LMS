<?php

namespace App\Services\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class FinancialAnalyticsReport
{
    public function __construct(private readonly PaymentReporting $payments) {}

    public function get(array $filters): array
    {
        $today = Carbon::today('UTC');
        $from = isset($filters['from']) ? Carbon::parse($filters['from'], 'UTC') : $today->copy()->subDays(29);
        $to = isset($filters['to']) ? Carbon::parse($filters['to'], 'UTC') : $today;
        $days = (int) $from->diffInDays($to) + 1;
        $currencies = $this->payments->currencies() ?: ['usd'];
        $currency = strtolower($filters['currency'] ?? $currencies[0]);
        $scope = ['currency' => $currency, 'status' => 'paid'];
        $period = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $previousPeriod = ['from' => $from->copy()->subDays($days)->toDateString(), 'to' => $from->copy()->subDay()->toDateString()];

        $current = $this->scope($scope + $period, $filters);
        $previous = $this->scope($scope + $previousPeriod, $filters);
        $total = (clone $current)->selectRaw('SUM(payments.amount) AS revenue, COUNT(*) AS sales, ROUND(AVG(payments.amount), 2) AS average_sale')->first();
        $prior = (string) (clone $previous)->sum('payments.amount');
        $revenue = $total->revenue ?? '0.00';
        $group = $filters['group_by'] ?? 'day';
        $currentTrend = $this->trend($current, $group, $period);
        $previousTrend = $this->trend($previous, $group, $previousPeriod);
        $sort = match ($filters['sort'] ?? 'revenue') { 'name' => 'name', 'sales' => 'sales', default => 'revenue' };

        $rows = (clone $current)->selectRaw('courses.id AS id, courses.title AS name, courses.thumbnail AS image,
            COUNT(*) AS sales, SUM(payments.amount) AS revenue, ROUND(AVG(payments.amount), 2) AS average_sale,
            ROUND(100 * SUM(payments.amount) / NULLIF(?, 0), 1) AS revenue_share', [$revenue])
            ->groupBy('courses.id', 'courses.title', 'courses.thumbnail')
            ->orderBy($sort, $sort === 'name' ? 'asc' : 'desc')->orderBy('id');

        return [
            'period' => $period, 'currency' => strtoupper($currency), 'currencies' => $currencies,
            'kpis' => [
                'revenue' => $revenue, 'sales' => (int) $total->sales, 'average_sale' => $total->average_sale,
                'growth' => (float) $prior > 0 ? round(100 * ((float) $revenue / (float) $prior - 1), 1) : null,
            ],
            'trend' => $currentTrend,
            'previous_trend' => $previousTrend,
            'top' => (clone $rows)->reorder('revenue', 'desc')->orderBy('id')->limit(5)->get(),
            'categories' => (clone $current)->leftJoin('categories', 'categories.id', '=', 'courses.category_id')
                ->selectRaw('categories.id, categories.name, SUM(payments.amount) AS total')
                ->groupBy('categories.id', 'categories.name')->orderByDesc('total')->get(),
            'rows' => $rows,
        ];
    }

    private function scope(array $scope, array $filters): Builder
    {
        return $this->payments->transactions($scope)->reorder()->setEagerLoads([])
            ->join('courses', 'courses.id', '=', 'payments.course_id')
            ->when($filters['category_id'] ?? null, fn ($query, $id) => $query->where('courses.category_id', $id))
            ->when($filters['instructor_id'] ?? null, fn ($query, $id) => $query->where('courses.instructor_id', $id))
            ->when(trim($filters['search'] ?? ''), function ($query, $search) {
                $term = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->whereRaw("courses.title LIKE ? ESCAPE '!'", [$term]);
            });
    }

    private function trend(Builder $query, string $group, array $period): array
    {
        $date = match ($group) {
            'week' => 'DATE_SUB(DATE(payments.created_at), INTERVAL WEEKDAY(payments.created_at) DAY)',
            'month' => "DATE_FORMAT(payments.created_at, '%Y-%m-01')",
            default => 'DATE(payments.created_at)',
        };

        $amounts = (clone $query)->selectRaw($date.' AS period, SUM(payments.amount) AS revenue')
            ->groupByRaw($date)->pluck('revenue', 'period');
        $start = Carbon::parse($period['from'], 'UTC');
        $end = Carbon::parse($period['to'], 'UTC')->min(Carbon::today('UTC'));
        $first = match ($group) {
            'week' => $start->copy()->startOfWeek(),
            'month' => $start->copy()->startOfMonth(),
            default => $start,
        };
        $rows = [];
        for ($day = $first; $day->lte($end);) {
            $label = $day->toDateString();
            $rows[] = ['period' => $label, 'revenue' => $amounts[$label] ?? '0.00'];
            match ($group) {
                'week' => $day->addWeek(),
                'month' => $day->addMonth(),
                default => $day->addDay(),
            };
        }

        return $rows;
    }
}
