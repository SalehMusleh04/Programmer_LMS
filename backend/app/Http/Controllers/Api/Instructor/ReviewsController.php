<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Models\Course;
use App\Models\Review;
use Illuminate\Http\Request;

class ReviewsController
{
    public function index(Request $request)
    {
        $request->validate([
            'type' => 'nullable|in:course,instructor',
            'course_id' => 'nullable|integer|min:1|prohibited_if:type,instructor',
            'rating' => 'nullable|integer|between:1,5',
            'search' => 'nullable|string|max:120',
            'sort' => 'nullable|in:newest,oldest,highest,lowest',
            'page' => 'sometimes|integer|min:1',
        ]);

        $instructor = $request->user();
        $userType = $instructor->getMorphClass();
        $courseType = (new Course)->getMorphClass();
        $myCourseIds = Course::where('instructor_id', $instructor->id)->select('id');

        $base = Review::query()->where(function ($q) use ($instructor, $userType, $courseType, $myCourseIds) {
            $q->where(function ($q) use ($instructor, $userType) {
                $q->where('reviewable_type', $userType)
                    ->where('reviewable_id', $instructor->id);
            })->orWhere(function ($q) use ($courseType, $myCourseIds) {
                $q->where('reviewable_type', $courseType)
                    ->whereIn('reviewable_id', $myCourseIds);
            });
        });

        $base
            ->when($request->type === 'instructor', fn ($q) => $q->where('reviewable_type', $userType))
            ->when($request->type === 'course', fn ($q) => $q->where('reviewable_type', $courseType))
            ->when($request->filled('course_id'), fn ($q) => $q
                ->where('reviewable_type', $courseType)
                ->where('reviewable_id', $request->integer('course_id')))
            ->when($request->filled('rating'), fn ($q) => $q->where('rating', $request->integer('rating')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = "%{$request->search}%";
                $q->where(fn ($q) => $q->where('comment', 'like', $term)
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $term)));
            });

        $counts = (clone $base)->selectRaw('rating, COUNT(*) AS amount')->groupBy('rating')->pluck('amount', 'rating');
        $total = $counts->sum();
        $score = $counts->map(fn ($amount, $rating) => $rating * $amount)->sum();
        $summary = [
            'total' => $total,
            'average_rating' => $total ? round($score / $total, 2) : 0,
            'distribution' => $counts,
        ];

        match ($request->sort) {
            'highest' => $base->orderByDesc('rating'),
            'lowest' => $base->orderBy('rating'),
            'oldest' => $base->oldest(),
            default => null,
        };
        $reviews = $base->with(['user:id,name,avatar', 'reviewable'])
            ->when($request->sort !== 'oldest', fn ($q) => $q->latest())
            ->orderByDesc('id')->paginate(15)
            ->through(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'created_at' => $r->created_at,
                'student' => [
                    'id' => $r->user?->id,
                    'name' => $r->user?->name,
                    'avatar_url' => $r->user?->avatar_url,
                ],
                'target' => $r->reviewable instanceof Course
                    ? ['type' => 'course', 'id' => $r->reviewable->id, 'title' => $r->reviewable->title]
                    : ['type' => 'instructor', 'id' => $r->reviewable?->id, 'title' => 'You'],
            ]);

        return response()->json([
            'summary' => $summary,
            'reviews' => $reviews,
            'courses' => $instructor->courses()->orderBy('title')->get(['id', 'title']),
        ]);
    }
}
