<?php

namespace App\Services\Admin;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use App\Models\QuizAttempt;
use Illuminate\Support\Carbon;

class LearningAnalytics
{
    public function forPeriod(Carbon $from, Carbon $until): array
    {
        $attempts = $this->latestAttempts($from, $until);

        return QuizAttempt::query()->fromSub($attempts, 'eligible')
            ->where('attempt_rank', 1)
            ->selectRaw('DATE(submitted_at) AS date, AVG(score) AS average_score, AVG(passed) * 100 AS pass_rate, COUNT(*) AS attempts')
            ->groupByRaw('DATE(submitted_at)')->orderBy('date')->get()->map(fn ($row) => [
                'date' => $row->date,
                'average_score' => round((float) $row->average_score, 1),
                'pass_rate' => round((float) $row->pass_rate, 1),
                'attempts' => (int) $row->attempts,
            ])->all();
    }

    public function courseAttempts(Carbon $from, Carbon $until): Builder
    {
        $courseSource = 'COALESCE(CASE WHEN quizzes.quizzable_type = ? THEN quizzes.quizzable_id END, quiz_section.course_id, lesson_section.course_id)';

        return QuizAttempt::query()->fromSub($this->latestAttempts($from, $until), 'eligible')
            ->join('quizzes', 'quizzes.id', '=', 'eligible.quiz_id')
            ->leftJoin('sections as quiz_section', function ($join) {
                $join->on('quiz_section.id', '=', 'quizzes.quizzable_id')->where('quizzes.quizzable_type', (new Section)->getMorphClass());
            })
            ->leftJoin('lessons as quiz_lesson', function ($join) {
                $join->on('quiz_lesson.id', '=', 'quizzes.quizzable_id')->where('quizzes.quizzable_type', (new Lesson)->getMorphClass());
            })
            ->leftJoin('sections as lesson_section', 'lesson_section.id', '=', 'quiz_lesson.section_id')
            ->where('eligible.attempt_rank', 1)
            ->join('courses as quiz_course', fn ($join) => $join->whereRaw('quiz_course.id = '.$courseSource, [(new Course)->getMorphClass()]))
            ->selectRaw('COALESCE(quiz_course.canonical_course_id, quiz_course.id) AS course_id, eligible.submitted_at, eligible.score, eligible.passed');
    }

    public function summarizeCourses(Builder $attempts, Builder $courses): array
    {
        $query = DB::query()->fromSub($attempts, 'results')->whereIn('course_id', $courses);
        $summary = (clone $query)->selectRaw('AVG(score) AS average_score, AVG(passed) * 100 AS pass_rate')->first();
        $trend = $query->selectRaw('DATE(submitted_at) AS period, AVG(score) AS average_score, AVG(passed) * 100 AS pass_rate')
            ->groupByRaw('DATE(submitted_at)')->orderBy('period')->get()->map(fn ($row) => [
                'period' => $row->period, 'average_score' => round((float) $row->average_score, 1), 'pass_rate' => round((float) $row->pass_rate, 1),
            ]);

        return ['average_score' => $summary->average_score === null ? null : round((float) $summary->average_score, 1),
            'pass_rate' => $summary->pass_rate === null ? null : round((float) $summary->pass_rate, 1), 'trend' => $trend];
    }
    private function latestAttempts(Carbon $from, Carbon $until): Builder
    {
        return QuizAttempt::query()->released()
            ->where('status', 'completed')
            ->where('submitted_at', '>=', $from)->where('submitted_at', '<', $until)
            ->select(['quiz_id', 'submitted_at', 'score', 'passed'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY user_id, quiz_id ORDER BY submitted_at DESC, id DESC) AS attempt_rank');
    }

    public function completionSnapshot(): array
    {
        $counts = Enrollment::query()->selectRaw('COUNT(*) AS enrollments, COUNT(completed_at) AS completed')->first();
        $total = (int) $counts->enrollments;

        return [
            'enrollments' => $total,
            'completion_rate' => $total > 0 ? round(100 * (int) $counts->completed / $total, 1) : null,
        ];
    }
}
