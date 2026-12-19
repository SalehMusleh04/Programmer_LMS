<?php

namespace App\Services\Admin;

use App\Models\Course;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PaymentReporting
{
    public function currencies(): array
    {
        return Payment::query()->distinct()->orderBy('currency')->pluck('currency')
            ->map(fn ($currency) => strtolower($currency))->unique()->values()->all();
    }

    public function transactions(array $filters): Builder
    {
        $query = $this->period($filters)->with(['user:id,name,email,avatar', 'course:id,title,thumbnail'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('payments.status', $status))
            ->when($filters['course_id'] ?? null, fn ($q, $id) => $q->where('course_id', $id));

        if ($term = trim($filters['search'] ?? '')) {
            $query->where(function (Builder $q) use ($term) {
                $q->whereHas('user', fn ($user) => $user->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))
                    ->orWhereHas('course', fn ($course) => $course->where('title', 'like', "%{$term}%"));
                if (ctype_digit($term)) {
                    $q->orWhere('id', $term);
                }
            });
        }

        $sort = $filters['sort'] ?? 'newest';
        if (!empty($filters['currency']) && in_array($sort, ['amount_asc', 'amount_desc'], true)) {
            $query->orderBy('amount', $sort === 'amount_asc' ? 'asc' : 'desc');
        }

        return $query->orderBy('created_at', $sort === 'oldest' ? 'asc' : 'desc')->orderByDesc('id');
    }

    public function statistics(array $filters): array
    {
        $currencies = $this->currencies();
        $currency = strtolower($filters['currency'] ?? $currencies[0] ?? 'usd');
        $base = $this->period([...$filters, 'currency' => $currency]);
        $counts = (clone $base)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $paid = (clone $base)->where('status', 'paid');
        $trend = (clone $paid)->selectRaw('DATE(created_at) AS date, SUM(amount) AS amount')
            ->groupByRaw('DATE(created_at)')->orderBy('date')->get()
            ->map(fn ($row) => ['date' => $row->date, 'amount' => $row->amount]);
        $courses = (clone $paid)->selectRaw('course_id, SUM(amount) AS revenue, COUNT(*) AS paid_count')
            ->groupBy('course_id')->orderByDesc('revenue')->orderBy('course_id')->limit(5)
            ->with('course:id,title,thumbnail')->get()
            ->map(fn ($row) => ['course' => $row->course, 'revenue' => $row->revenue, 'paid_count' => (int) $row->paid_count]);

        return [
            'currency' => strtoupper($currency),
            'currencies' => $currencies,
            'revenue' => (string) $paid->sum('amount'),
            'total' => (int) $counts->sum(),
            'paid' => (int) ($counts['paid'] ?? 0),
            'pending' => (int) ($counts['pending'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
            'trend' => $trend,
            'courses' => $courses,
        ];
    }

    public function courseOptions(?string $search, ?int $selected): array
    {
        return Course::query()->whereIn('id', Payment::query()->select('course_id'))
            ->when($search, fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$selected ?? 0])
            ->orderBy('title')->orderBy('id')->limit(50)->get(['id', 'title'])->all();
    }

    private function period(array $filters): Builder
    {
        return Payment::query()
            ->when($filters['currency'] ?? null, fn ($q, $currency) => $q->whereRaw('LOWER(payments.currency) = ?', [strtolower($currency)]))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('payments.created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('payments.created_at', '<', Carbon::parse($to, 'UTC')->addDay()->startOfDay()));
    }
}
