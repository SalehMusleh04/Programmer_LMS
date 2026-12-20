<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\HomeController;
use App\Models\Category;
use App\Services\Instructor\CourseRevisionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class MyCoursesController extends Controller
{
    public function index(Request $request, CourseRevisionService $revisions)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:draft,published,archived'],
            'category' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:newest,oldest,title'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $courses = $request->user()->courses()->with('category:id,name')->withCount('enrollments')->withAvg('reviews', 'rating');
        if (Schema::hasTable('course_submissions')) {
            $courses->with('latestSubmission');
        }
        $courses->when($request->filled('search'), fn ($query) => $query->where('title', 'like', '%'.$request->input('search').'%'));
        $courses->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')));
        $courses->when($request->filled('category'), fn ($query) => $query->where('category_id', $request->integer('category')));

        match ($request->input('sort')) {
            'oldest' => $courses->oldest(),
            'title' => $courses->orderBy('title'),
            default => $courses->latest(),
        };

        $page = $courses->paginate(12)->withQueryString();
        $owner = $request->user();
        $page->getCollection()->transform(function ($course) use ($revisions, $owner) {
            $course->setAttribute('thumbnail_url', HomeController::fileUrl($course->thumbnail));
            if (! \Illuminate\Support\Facades\Schema::hasTable('course_versions')) {
                $course->setAttribute('quiz_source_id', $course->id);
                $course->setAttribute('quiz_source_editable', $course->status === 'draft');
                return $course;
            }
            $canonical = $revisions->canonical($course);
            if ($canonical->status === 'archived') {
                $course->setAttribute('quiz_source_id', null);
                $course->setAttribute('quiz_source_editable', false);
                return $course;
            }
            $course->setAttribute('quiz_source_id', $canonical->id);
            $course->setAttribute('quiz_source_editable', true);
            return $course;
        });

        return response()->json([
            'courses' => $page,
            'categories' => Category::whereIn('id', $request->user()->courses()->select('category_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
