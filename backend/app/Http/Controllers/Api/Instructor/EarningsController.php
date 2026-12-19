<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\EarningsRequest;
use App\Models\Course;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;

class EarningsController extends Controller
{
    public function __invoke(EarningsRequest $request)
    {
        $filters = $request->validated();
        $instructor = $request->user();
        $filtered = $this->filteredPayments($instructor->id, $filters);
        $paid = (clone $filtered)->where('payments.status', 'paid');

        $grossByCurrency = (clone $paid)
            ->selectRaw('upper(payments.currency) as currency, sum(payments.amount) as gross_paid_sales')
            ->groupByRaw('upper(payments.currency)')
            ->orderBy('currency')
            ->get();

        $courseSales = (clone $paid)
            ->join('courses as sales_courses', 'sales_courses.id', '=', 'payments.course_id')
            ->selectRaw('payments.course_id, sales_courses.title as course_title, upper(payments.currency) as currency, sum(payments.amount) as gross_paid_sales, count(*) as confirmed_purchases')
            ->groupBy('payments.course_id', 'sales_courses.title')
            ->groupByRaw('upper(payments.currency)')
            ->orderBy('sales_courses.title')
            ->orderBy('currency')
            ->get();

        $transactions = (clone $filtered)
            ->join('courses as transaction_courses', 'transaction_courses.id', '=', 'payments.course_id')
            ->select([
                'payments.id',
                'payments.course_id',
                'transaction_courses.title as course_title',
                'payments.amount',
                'payments.currency',
                'payments.status',
                'payments.created_at as paid_at',
            ])
            ->orderByDesc('payments.created_at')
            ->orderByDesc('payments.id')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return response()->json([
            'summary' => [
                'gross_paid_sales' => $grossByCurrency,
                'confirmed_purchase_count' => (int) (clone $paid)->count('payments.id'),
            ],
            'course_sales' => $courseSales,
            'transactions' => $transactions,
            'courses' => Course::query()->where('instructor_id', $instructor->id)->orderBy('title')->get(['id', 'title']),
            'filters' => [
                'course_id' => $filters['course_id'] ?? null,
                'from_date' => $filters['from_date'] ?? null,
                'to_date' => $filters['to_date'] ?? null,
                'status' => $filters['status'] ?? null,
            ],
        ]);
    }

    private function filteredPayments(int $instructorId, array $filters): Builder
    {
        return Payment::query()
            ->whereHas('course', fn (Builder $course) => $course->where('instructor_id', $instructorId))
            ->when(isset($filters['course_id']), fn (Builder $query) => $query->where('payments.course_id', $filters['course_id']))
            ->when(isset($filters['from_date']), fn (Builder $query) => $query->whereDate('payments.created_at', '>=', $filters['from_date']))
            ->when(isset($filters['to_date']), fn (Builder $query) => $query->whereDate('payments.created_at', '<=', $filters['to_date']))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('payments.status', $filters['status']));
    }
}
