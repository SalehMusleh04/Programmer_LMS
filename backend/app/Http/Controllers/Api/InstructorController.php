<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;

class InstructorController extends Controller
{
    // GET /api/instructors/{id}  (public) -> the instructor's public page
    public function show(int $id)
    {
        // only active instructors have a public page (not pending / banned)
        $instructor = User::where('role', 'instructor')
            ->where('status', 'active')
            ->findOrFail($id);

        $courses = Course::where('instructor_id', $instructor->id)
            ->where('status', 'published')
            ->with(['instructor:id,name,avatar', 'category:id,name,slug'])
            ->withCount(['enrollments', 'reviews'])
            ->withAvg('reviews', 'rating')
            ->latest()
            ->get();

        $courseIds = $courses->pluck('id');

        // rating of all their courses together
        $coursesRating = Review::where('reviewable_type', 'course')
            ->whereIn('reviewable_id', $courseIds)
            ->avg('rating');

        return response()->json([
            'instructor' => [
                'id'        => $instructor->id,
                'name'      => $instructor->name,
                'avatar'    => HomeController::fileUrl($instructor->avatar),
                'bio'       => $instructor->bio,
                'joined_at' => $instructor->created_at,
                // NOTE: no email / phone here -> this page is public
            ],
            'stats' => [
                'courses'        => $courses->count(),
                // distinct: a student in 2 of their courses counts once
                'students'       => Enrollment::whereIn('course_id', $courseIds)->distinct('user_id')->count('user_id'),
                'courses_rating' => round((float) $coursesRating, 1),
                'reviews'        => $instructor->reviews()->count(),
            ],
            'courses' => $courses->map(fn ($course) => HomeController::formatCourse($course)),
        ]);
    }
}