<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\HomeController;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    public function __invoke(Request $request)
    {
        $instructor = $request->user();
        $courseIds = $instructor->courses()->select('courses.id');
        $counts = $instructor->courses()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $sales = Payment::whereIn('course_id', $courseIds)->where('status', 'paid')
            ->selectRaw('upper(currency) as currency, sum(amount) as gross, count(*) as sales')
            ->groupByRaw('upper(currency)')->orderBy('currency')->get();
        $enrollments = Enrollment::whereIn('course_id', $courseIds);

        $recent = $instructor->courses()->with('category:id,name')->withCount('enrollments')->withAvg('reviews', 'rating')->latest()->limit(4)->get();
        $recent->each(fn ($course) => $course->setAttribute('thumbnail_url', HomeController::fileUrl($course->thumbnail)));

        return response()->json([
            'instructor' => $instructor->only('id', 'name', 'avatar'),
            'total' => (int) $counts->sum(),
            'published' => (int) ($counts['published'] ?? 0),
            'draft' => (int) ($counts['draft'] ?? 0),
            'students' => (clone $enrollments)->distinct()->count('user_id'),
            'sales' => $sales,
            'recent' => $recent,
            'activity' => (clone $enrollments)->join('courses', 'courses.id', '=', 'enrollments.course_id')
                ->latest('enrolled_at')->orderByDesc('enrollments.id')->limit(4)
                ->get(['courses.title', 'enrolled_at']),
        ]);
    }
}
