<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AnalyticsReportRequest;
use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use App\Services\Admin\AiAnalyticsReport;
use App\Services\Admin\CourseAnalyticsReport;
use App\Services\Admin\CsvDownload;
use App\Services\Admin\FinancialAnalyticsReport;
use App\Services\Admin\UserAnalyticsReport;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsReportController extends Controller
{
    public function options(AnalyticsReportRequest $request, string $entity): JsonResponse
    {
        [$query, $field] = match ($entity) {
            'categories' => [Category::query(), 'name'],
            'instructors' => [User::query()->where('role', 'instructor'), 'name'],
            'courses' => [Course::query()->canonical(), 'title'],
        };
        $term = trim($request->validated('search') ?? '');
        if ($term !== '') {
            $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("{$field} LIKE ? ESCAPE '!'", [$pattern]);
        }

        return response()->json(['data' => $query->orderBy($field)->orderBy('id')->limit(25)
            ->get(['id', $field.' as title'])]);
    }
    public function users(AnalyticsReportRequest $request, UserAnalyticsReport $report): JsonResponse
    {
        $data = $report->get($request->validated());
        $page = $request->integer('page', 1);
        $perPage = $request->integer('per_page', 15);
        $rows = $data['rows'];

        return response()->json(['data' => [
            ...$data,
            'trend' => $rows,
            'rows' => $rows->forPage($page, $perPage)->values(),
            'meta' => ['total' => $rows->count(), 'current_page' => $page, 'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($rows->count() / $perPage)),
                'from' => $rows->forPage($page, $perPage)->isEmpty() ? null : ($page - 1) * $perPage + 1,
                'to' => $rows->forPage($page, $perPage)->isEmpty() ? null : min($page * $perPage, $rows->count())],
        ]]);
    }

    public function exportUsers(AnalyticsReportRequest $request, UserAnalyticsReport $report): StreamedResponse
    {
        return CsvDownload::stream('athar-users-analytics.csv', ['Period (UTC)', 'Students', 'Instructors', 'Total'],
            $report->get($request->validated())['rows'], fn ($row) => array_values($row));
    }

    public function detail(
        AnalyticsReportRequest $request,
        string $report,
        CourseAnalyticsReport $courses,
        FinancialAnalyticsReport $financial,
    ): JsonResponse {
        $data = $report === 'financial'
            ? $financial->get($request->validated())
            : $courses->get($report, $request->validated());
        $page = $data['rows']->paginate($request->integer('per_page', 15));
        unset($data['rows']);

        return response()->json(['data' => $data + [
            'rows' => $page->items(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]]);
    }

    public function exportDetail(
        AnalyticsReportRequest $request,
        string $report,
        CourseAnalyticsReport $courses,
        FinancialAnalyticsReport $financial,
    ): StreamedResponse {
        $data = $report === 'financial'
            ? $financial->get($request->validated())
            : $courses->get($report, $request->validated());
        $columns = match ($report) {
            'instructors' => ['name', 'courses', 'enrollments', 'rating', 'completion'],
            'financial' => ['name', 'sales', 'revenue', 'average_sale', 'revenue_share'],
            'learning' => ['name', 'enrollments', 'completed', 'completion', 'average_score', 'pass_rate'],
            default => ['name', 'instructor', 'enrollments', 'rating', 'completion'],
        };

        return CsvDownload::stream("athar-{$report}-analytics.csv", $columns, $data['rows']->cursor(),
            fn ($row) => array_map(fn ($field) => $row->{$field}, $columns));
    }

    public function ai(AnalyticsReportRequest $request, AiAnalyticsReport $report): JsonResponse
    {
        $data = $report->get($request->validated());
        $rows = $data['rows'];
        $page = $request->integer('page', 1);
        $size = $request->integer('per_page', 15);
        $subset = $rows->forPage($page, $size)->values();

        return response()->json(['data' => [
            ...$data, 'trend' => $rows, 'rows' => $subset,
            'meta' => ['total' => $rows->count(), 'current_page' => $page, 'per_page' => $size,
                'last_page' => max(1, (int) ceil($rows->count() / $size)),
                'from' => $subset->isEmpty() ? null : ($page - 1) * $size + 1,
                'to' => $subset->isEmpty() ? null : ($page - 1) * $size + $subset->count()],
        ]]);
    }

    public function exportAi(AnalyticsReportRequest $request, AiAnalyticsReport $report): StreamedResponse
    {
        $columns = ['period', 'feature', 'requests', 'successful', 'failed', 'unresolved', 'unknown', 'http_success_rate'];

        return CsvDownload::stream('athar-ai-analytics.csv', $columns, $report->get($request->validated())['rows'],
            fn ($row) => array_map(fn ($field) => $row[$field], $columns));
    }
}
