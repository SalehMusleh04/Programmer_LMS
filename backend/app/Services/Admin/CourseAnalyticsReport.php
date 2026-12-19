<?php

namespace App\Services\Admin;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CourseAnalyticsReport
{
    public function __construct(private readonly LearningAnalytics $learning) {}

    public function get(string $type, array $filters): array
    {
        $today = Carbon::today('UTC');
        $from = isset($filters['from']) ? Carbon::parse($filters['from'], 'UTC') : $today->copy()->subDays(29);
        $to = isset($filters['to']) ? Carbon::parse($filters['to'], 'UTC') : $today;
        $until = $to->copy()->addDay();

        $courses = Course::query()->canonical()
            ->when($filters['category_id'] ?? null, fn ($query, $id) => $query->where('courses.category_id', $id))
            ->when($filters['instructor_id'] ?? null, fn ($query, $id) => $query->where('courses.instructor_id', $id))
            ->when($filters['course_id'] ?? null, fn ($query, $id) => $query->where('courses.id', $id));
        if ($type !== 'learning') {
            $courses->where('courses.status', 'published')->where('courses.created_at', '>=', $from)->where('courses.created_at', '<', $until);
        }
        if ($search = trim($filters['search'] ?? '')) {
            $search = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $column = $type === 'instructors' ? 'teachers.name' : 'courses.title';
            $courses->whereRaw("{$column} LIKE ? ESCAPE '!'", [$search]);
        }

        $enrollments = Enrollment::query()->where('enrolled_at', '>=', $from)->where('enrolled_at', '<', $until)
            ->selectRaw('course_id, COUNT(*) AS enrollments, SUM(CASE WHEN completed_at < ? THEN 1 ELSE 0 END) AS completed, SUM(CASE WHEN progress_percent = 0 AND completed_at IS NULL THEN 1 ELSE 0 END) AS not_started', [$until])
            ->groupBy('course_id');
        $ratings = Review::query()->where('reviewable_type', (new Course)->getMorphClass())
            ->selectRaw('reviewable_id, SUM(rating) AS rating_sum, COUNT(*) AS rating_count')
            ->groupBy('reviewable_id');

        $base = $courses->join('users as teachers', 'teachers.id', '=', 'courses.instructor_id')
            ->leftJoin('categories', 'categories.id', '=', 'courses.category_id')
            ->leftJoinSub($enrollments, 'cohort', 'cohort.course_id', '=', 'courses.id')
            ->leftJoinSub($ratings, 'rating_totals', 'rating_totals.reviewable_id', '=', 'courses.id');

        $summary = (clone $base)->selectRaw('COUNT(*) AS courses, COUNT(DISTINCT teachers.id) AS instructors,
            COALESCE(SUM(cohort.enrollments), 0) AS enrollments,
            COALESCE(SUM(cohort.completed), 0) AS completed,
            COALESCE(SUM(cohort.not_started), 0) AS not_started,
            SUM(rating_sum) / NULLIF(SUM(rating_count), 0) AS rating')->first();
        $total = (int) $summary->enrollments;
        $completed = (int) $summary->completed;

        $learningStats = [];
        if ($type === 'learning') {
            $attempts = $this->learning->courseAttempts($from, $until);
            $learningStats = $this->learning->summarizeCourses(clone $attempts, (clone $base)->select('courses.id'));
            $byCourse = DB::query()->fromSub($attempts, 'results')
                ->selectRaw('course_id, ROUND(AVG(score), 1) AS average_score, ROUND(AVG(passed) * 100, 1) AS pass_rate')->groupBy('course_id');
            $base->leftJoinSub($byCourse, 'quiz_results', 'quiz_results.course_id', '=', 'courses.id');
        }
        $rows = $type === 'instructors' ? $this->instructorRows(clone $base) : $this->courseRows(clone $base);
        if ($type === 'learning') {
            $rows->addSelect(['quiz_results.average_score', 'quiz_results.pass_rate']);
        }
        $sort = match ($filters['sort'] ?? 'enrollments') {
            'name' => 'name',
            'rating' => 'rating',
            'completion' => 'completion',
            default => 'enrollments',
        };
        $rows->orderBy($sort, $sort === 'name' ? 'asc' : 'desc')->orderBy('id');

        $newInstructors = User::query()->where('role', 'instructor')->where('created_at', '>=', $from)->where('created_at', '<', $until);
        if ($type === 'instructors' && (!empty($filters['category_id']) || !empty($filters['search']))) {
            $newInstructors->whereIn('id', (clone $base)->select('teachers.id'));
        }

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'trend' => $learningStats['trend'] ?? [],
            'kpis' => [
                'average_score' => $learningStats['average_score'] ?? null, 'pass_rate' => $learningStats['pass_rate'] ?? null,
                'courses' => (int) $summary->courses, 'instructors' => (int) $summary->instructors,
                'new_instructors' => $type === 'instructors' ? $newInstructors->count() : null,
                'enrollments' => $total, 'completed' => $completed,
                'not_started' => (int) $summary->not_started,
                'rating' => $summary->rating === null ? null : round((float) $summary->rating, 2),
                'completion' => $total ? round(100 * $completed / $total, 1) : null,
                'average_enrollments' => $summary->instructors ? round($total / $summary->instructors, 1) : null,
            ],
            'top' => (clone $rows)->reorder($type === 'learning' ? 'completion' : 'enrollments', 'desc')->orderBy('id')->limit(5)->get(),
            'productivity' => $type === 'instructors' ? (clone $rows)->reorder('courses', 'desc')->orderBy('id')->limit(8)->get() : [],
            'categories' => (clone $base)->selectRaw('categories.id, categories.name, COUNT(*) AS total')
                ->groupBy('categories.id', 'categories.name')->orderByDesc('total')->get(),
            'rows' => $rows,
        ];
    }

    private function instructorRows(Builder $query): Builder
    {
        return $query->selectRaw('teachers.id AS id, teachers.name AS name, teachers.avatar AS image,
            COUNT(*) AS courses, COALESCE(SUM(cohort.enrollments), 0) AS enrollments,
            COALESCE(SUM(cohort.completed), 0) AS completed,
            SUM(rating_sum) / NULLIF(SUM(rating_count), 0) AS rating,
            ROUND(100 * SUM(cohort.completed) / NULLIF(SUM(cohort.enrollments), 0), 1) AS completion')
            ->groupBy('teachers.id', 'teachers.name', 'teachers.avatar');
    }

    private function courseRows(Builder $query): Builder
    {
        return $query->selectRaw('courses.id AS id, courses.title AS name, courses.thumbnail AS image,
            teachers.name AS instructor, COALESCE(cohort.enrollments, 0) AS enrollments,
            COALESCE(cohort.completed, 0) AS completed, rating_sum / NULLIF(rating_count, 0) AS rating,
            ROUND(100 * COALESCE(cohort.completed, 0) / NULLIF(cohort.enrollments, 0), 1) AS completion');
    }
}
