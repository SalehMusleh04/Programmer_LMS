<?php

namespace App\Services\Admin;

use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\User;

class RoleAccountDetails
{
    public function get(User $user, array $pages): array
    {
        $summary = [];
        if ($user->isInstructor()) {
            $courses = $user->courses();
            $courseIds = $user->courses()->select('id');
            $applications = $user->instructorApplications()->select([
                'id', 'specialization', 'experience_years', 'portfolio_url', 'github_url',
                'status', 'admin_note', 'created_at', 'reviewed_at',
            ]);

            $rating = $user->reviews()->avg('rating');
            $summary = [
                'professional' => (clone $applications)->orderByDesc('id')->first(),
                'average_rating' => $rating === null ? null : round((float) $rating, 2),
                'sales' => Payment::whereIn('course_id', $courseIds)
                    ->where('status', 'paid')
                    ->selectRaw('UPPER(currency) as currency, SUM(amount) as amount, COUNT(*) as count')
                    ->groupByRaw('UPPER(currency)')
                    ->orderBy('currency')
                    ->get(),
            ];

            $sections = [
                'published_courses' => (clone $courses)->where('status', 'published')->select(['id', 'title', 'level']),
                'draft_courses' => $courses->where('status', 'draft')->select(['id', 'title', 'level']),
                'enrollments' => Enrollment::whereIn('course_id', $courseIds)->with(['course:id,title', 'user:id,name'])
                    ->select(['id', 'course_id', 'user_id', 'enrolled_at']),
                'applications' => $applications,
            ];
        } else {
            $sections = [
                'enrollments' => $user->enrollments()->with('course:id,title')
                    ->select(['id', 'course_id', 'enrolled_at', 'completed_at', 'progress_percent']),
                'quiz_results' => $user->quizAttempts()->whereNotNull('submitted_at')->with('quiz:id,title')
                    ->select(['id', 'quiz_id', 'attempt_number', 'status', 'score', 'passed', 'submitted_at']),
                'payments' => $user->payments()->with('course:id,title')
                    ->select(['id', 'course_id', 'amount', 'currency', 'status', 'created_at']),
                'reviews' => $user->writtenReviews()->with('reviewable')
                    ->select(['id', 'reviewable_id', 'reviewable_type', 'rating', 'comment', 'created_at']),
                'certificates' => Certificate::where('user_id', $user->id)->with('course:id,title')
                    ->select(['id', 'course_id', 'certificate_code', 'final_score', 'issued_at']),
            ];
        }

        foreach ($sections as $name => $query) {
            $page = $query->orderByDesc('id')->paginate(10, ['*'], $name, (int) ($pages[$name] ?? 1));
            $rows = $page->items();
            if ($name === 'reviews') {
                $rows = array_map(fn ($review) => [
                    'id' => $review->id,
                    'subject' => $review->reviewable?->title ?? $review->reviewable?->name,
                    'rating' => $review->rating,
                    'comment' => $review->comment,
                    'created_at' => $review->created_at,
                ], $rows);
            }

            $summary[$name] = [
                'data' => $rows,
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'total' => $page->total(),
                    'from' => $page->firstItem(),
                    'to' => $page->lastItem(),
                ],
            ];
        }

        return $summary;
    }
}
