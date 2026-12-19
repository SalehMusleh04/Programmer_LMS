<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    // GET /api/courses?search=&category=&level=&price=&rating=&sort=&page=
    public function index(Request $request)
    {
        $request->validate([
            'search'   => 'nullable|string|max:100',
            'category' => 'nullable|integer|exists:categories,id',
            'level'    => 'nullable|in:beginner,intermediate,advanced',
            'price'    => 'nullable|in:free,paid',
            'rating'   => 'nullable|numeric|min:1|max:5',
            'sort'     => 'nullable|in:newest,popular,rating,price_low,price_high',
        ]);

        // only published courses are public
        $query = Course::where('status', 'published')
            ->with(['instructor:id,name,avatar', 'category:id,name,slug'])
            ->withCount(['enrollments', 'reviews'])
            ->withAvg('reviews', 'rating');

        // 1) search in title, description, or instructor name
        $query->when($request->search, function ($q, $search) {
            $q->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhereHas('instructor', fn ($q) => $q->where('name', 'like', "%{$search}%"));
            });
        });

        // 2) filters
        $query->when($request->category, fn ($q, $id) => $q->where('category_id', $id));
        $query->when($request->level, fn ($q, $level) => $q->where('level', $level));
        $query->when($request->price === 'free', fn ($q) => $q->where('price', 0));
        $query->when($request->price === 'paid', fn ($q) => $q->where('price', '>', 0));

        // rating: we use a sub-query (not having) so paginate() can count correctly
        $query->when($request->rating, fn ($q, $rating) => $q->whereRaw(
            "(select avg(rating) from reviews where reviews.reviewable_type = 'course' and reviews.reviewable_id = courses.id and reviews.is_hidden = false) >= ?",
            [$rating]
        ));

        // 3) sorting
        match ($request->sort) {
            'popular'    => $query->orderByDesc('enrollments_count'),
            'rating'     => $query->orderByDesc('reviews_avg_rating'),
            'price_low'  => $query->orderBy('price'),
            'price_high' => $query->orderByDesc('price'),
            default      => $query->latest(),
        };

        // 4) 9 courses per page, same card shape as the home page
        $courses = $query->paginate(9)
            ->withQueryString()
            ->through(fn ($course) => HomeController::formatCourse($course));

        return response()->json($courses);
    }
}
