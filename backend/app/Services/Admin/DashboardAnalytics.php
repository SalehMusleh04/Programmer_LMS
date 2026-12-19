<?php

namespace App\Services\Admin;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\InstructorApplication;
use App\Models\Payment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Carbon;

class DashboardAnalytics
{
    public function __construct(
        private readonly PaymentReporting $payments,
        private readonly LearningAnalytics $learning,
    ) {}

    public function get(array $filters): array
    {
        $today = Carbon::today('UTC');
        $from = isset($filters['from']) ? Carbon::parse($filters['from'], 'UTC') : $today->copy()->subDays(29);
        $to = isset($filters['to']) ? Carbon::parse($filters['to'], 'UTC') : $today;
        $until = $to->copy()->addDay();
        $period = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $payments = $this->payments->statistics($period + $filters);
        $roles = User::query()->selectRaw('role, COUNT(*) AS total')->groupBy('role')->pluck('total', 'role');
        $pending = InstructorApplication::query()->where('status', 'pending')->count();
        $reviews = $this->reviewActivity();

        $growth = User::query()->whereIn('role', ['student', 'instructor'])
            ->where('created_at', '>=', $from)->where('created_at', '<', $until)
            ->selectRaw('DATE(created_at) AS date, role, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at), role')->get()->groupBy('date');
        $days = [];
        for ($day = $from->copy(); $day->lt($until); $day->addDay()) {
            $date = $day->toDateString();
            $counts = $growth->get($date, collect())->pluck('total', 'role');
            $days[] = ['date' => $date, 'students' => (int) ($counts['student'] ?? 0), 'instructors' => (int) ($counts['instructor'] ?? 0)];
        }

        $enrollments = Enrollment::query()->where('enrolled_at', '>=', $from)->where('enrolled_at', '<', $until);

        return [
            'period' => $period,
            'currency' => $payments['currency'],
            'currencies' => $payments['currencies'] ?: ['usd'],
            'total_users' => (int) $roles->sum(),
            'kpis' => $this->learning->completionSnapshot() + [
                'students' => (int) ($roles['student'] ?? 0),
                'instructors' => (int) ($roles['instructor'] ?? 0),
                'revenue' => $payments['revenue'],
                'published_courses' => Course::query()->where('status', 'published')->count(),
                'pending_applications' => $pending,
                'ai_hidden_reviews' => $reviews['hidden'],
            ],
            'user_growth' => $days,
            'top_courses' => (clone $enrollments)->selectRaw('course_id, COUNT(*) AS total')
                ->groupBy('course_id')->orderByDesc('total')->orderBy('course_id')->limit(5)
                ->with('course:id,title,thumbnail')->get(),
            'enrollments_by_category' => $enrollments->join('courses', 'courses.id', '=', 'enrollments.course_id')
                ->leftJoin('categories', 'categories.id', '=', 'courses.category_id')
                ->selectRaw('categories.id, categories.name, COUNT(*) AS total')
                ->groupBy('categories.id', 'categories.name')->orderByDesc('total')->orderBy('categories.id')->get(),
            'learning_performance' => $this->learning->forPeriod($from, $until),
            'revenue_trend' => $payments['trend'],
            'action_center' => [
                'pending_applications' => $pending,
                'hidden_needing_review' => $reviews['human'],
                'failed_moderation' => $reviews['failed'],
            ],
            'recent_activity' => $this->recentActivity($reviews['activity']),
        ];
    }

    private function reviewActivity(): array
    {
        $query = Review::withoutGlobalScope(Review::VISIBILITY_SCOPE);
        $result = ['hidden' => 0, 'human' => 0, 'failed' => (clone $query)->where('moderation_status', 'failed')->count()];
        $activity = [];

        foreach ($query->whereNotNull('moderation_data')->select(['id', 'is_hidden', 'moderation_status', 'moderation_data'])->lazyById(250) as $review) {
            $hides = ReviewReporting::hidingEvents($review);
            foreach ($hides as $event) {
                if (($event['source'] ?? null) === 'ai' && isset($event['at'])) {
                    $activity[] = ['type' => 'review_hidden', 'id' => $review->id, 'at' => $event['at'], 'path' => '/admin/reviews/'.$review->id];
                    $activity = $this->newest($activity);
                }
            }

            if ($review->is_hidden && (end($hides)['source'] ?? null) === 'ai') {
                $result['hidden']++;
                if (ReviewReporting::needsHiddenReview($review, $hides)) {
                    $result['human']++;
                }
            }
        }

        return $result + ['activity' => $activity];
    }

    private function recentActivity(array $activity): array
    {
        $sources = [
            ['student_registered', User::query()->where('role', 'student'), 'created_at', '/admin/students/'],
            ['instructor_registered', User::query()->where('role', 'instructor'), 'created_at', '/admin/instructors/'],
            ['application_submitted', InstructorApplication::query(), 'created_at', null],
            ['application_approved', InstructorApplication::query()->where('status', 'approved'), 'reviewed_at', null],
            ['application_rejected', InstructorApplication::query()->where('status', 'rejected'), 'reviewed_at', null],
            ['payment_received', Payment::query()->where('status', 'paid'), 'created_at', '/admin/payments/'],
            ['course_enrollment', Enrollment::query(), 'enrolled_at', null],
            ['course_completed', Enrollment::query(), 'completed_at', null],
        ];

        foreach ($sources as [$type, $query, $dateField, $path]) {
            foreach ($query->whereNotNull($dateField)->orderByDesc($dateField)->orderByDesc('id')->limit(5)->get(['id', $dateField]) as $row) {
                $activity[] = [
                    'type' => $type,
                    'id' => $row->id,
                    'at' => Carbon::parse($row->{$dateField}, 'UTC')->toIso8601String(),
                    'path' => $path === null ? null : $path.$row->id,
                ];
            }
        }

        return $this->newest($activity);
    }

    private function newest(array $events): array
    {
        usort($events, fn ($left, $right) => [strtotime($right['at']), $right['type'], $right['id']]
            <=> [strtotime($left['at']), $left['type'], $left['id']]);

        return array_slice($events, 0, 5);
    }
}
