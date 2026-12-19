<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class HomeController extends Controller
{
    // GET /api/home  (public) -> everything the home page needs in one request
    public function index()
    {
        $stats = [
            'courses'     => Course::where('status', 'published')->count(),
            'students'    => User::where('role', 'student')->count(),
            'instructors' => User::where('role', 'instructor')->where('status', 'active')->count(),
        ];

        // categories that have at least one published course
        $categories = Category::withCount(['courses' => fn ($q) => $q->where('status', 'published')])
            ->having('courses_count', '>', 0)
            ->orderByDesc('courses_count')
            ->take(8)
            ->get(['id', 'name', 'slug']);

        // latest 8 published courses
        $courses = Course::where('status', 'published')
            ->with(['instructor:id,name,avatar', 'category:id,name,slug'])
            ->withCount('enrollments')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->latest()
            ->take(8)
            ->get()
            ->map(fn ($course) => self::formatCourse($course));

        return response()->json([
            'stats'      => $stats,
            'categories' => $categories,
            'courses'    => $courses,
        ]);
    }

    // shared shape for a course card (we reuse it in the course list later)
    public static function formatCourse(Course $course): array
    {
        return [
            'id'            => $course->id,
            'title'         => $course->title,
            'description'   => $course->description,
            'thumbnail'     => self::fileUrl($course->thumbnail),
            'price'         => (float) $course->price,
            'is_free'       => ! $course->isPaid(),
            'level'         => $course->level,
            'category'      => $course->category,
            'instructor'    => $course->instructor ? [
                'id'     => $course->instructor->id,
                'name'   => $course->instructor->name,
                'avatar' => self::fileUrl($course->instructor->avatar),
            ] : null,
            'students_count' => $course->enrollments_count ?? 0,
            'rating'         => round((float) ($course->reviews_avg_rating ?? 0), 1),
            'reviews_count'  => $course->reviews_count ?? 0,
        ];
    }

    // thumbnails/avatars are saved in storage/app/public -> turn the path into a full URL
    public static function fileUrl(?string $path): ?string
    {
        if (! $path) return null;
        if (str_starts_with($path, 'http')) return $path;
        $segments = array_map('rawurlencode', explode('/', ltrim($path, '/')));
        $encodedPath = implode('/', $segments);
        $request = request();

        if ($request->getHost() && config('filesystems.disks.public.driver') === 'local') {
            return $request->getSchemeAndHttpHost().'/storage/'.$encodedPath;
        }

        return Storage::disk('public')->url($path);
    }
}
