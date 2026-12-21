<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CourseIndexRequest;
use App\Models\Course;
use App\Services\Admin\CatalogStatistics;
use App\Services\Admin\CourseManagement;
use App\Services\Admin\CsvDownload;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseController extends Controller
{
    public function index(CourseIndexRequest $request, CourseManagement $courses): AnonymousResourceCollection
    {
        $filters = $request->validated();

        return JsonResource::collection($courses->query($filters)->latest()->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)->appends($filters));
    }

    public function statistics(CatalogStatistics $statistics): array
    {
        $counts = Course::query()->canonical()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return ['data' => $statistics->get(Course::query()->canonical(), [
            'published' => (int) ($counts['published'] ?? 0),
            'draft' => (int) ($counts['draft'] ?? 0),
            'archived' => (int) ($counts['archived'] ?? 0),
        ])];
    }

    public function export(CourseIndexRequest $request, CourseManagement $courses): StreamedResponse
    {
        return CsvDownload::stream('athar-courses.csv', [
            'ID', 'Title', 'Instructor', 'Category', 'Status', 'Level', 'Price (USD)', 'Average Rating',
            'Enrollments', 'Created Date (UTC)',
        ], $courses->query($request->validated())->lazyByIdDesc(500),
            fn (Course $course) => [
                $course->id, $course->title, $course->instructor?->name, $course->category?->name,
                $course->status, $course->level, $course->price, $course->reviews_avg_rating,
                $course->enrollments_count, $course->created_at?->toDateString(),
            ]);
    }

    public function show(CourseManagement $courses, int $id): JsonResource
    {
        return new JsonResource($courses->details($id));
    }

    public function unpublish(CourseManagement $courses, int $id): array
    {
        $course = $courses->unpublish($id);

        return ['data' => ['id' => $course->id, 'status' => $course->status]];
    }
}
