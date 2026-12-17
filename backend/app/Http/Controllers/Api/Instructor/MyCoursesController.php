<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class MyCoursesController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:draft,published'],
            'category' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:newest,oldest,title'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $courses = $request->user()->courses()->with('category:id,name')->withCount('enrollments')->withAvg('reviews', 'rating');
        $courses->when($request->filled('search'), fn ($query) => $query->where('title', 'like', '%'.$request->input('search').'%'));
        $courses->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')));
        $courses->when($request->filled('category'), fn ($query) => $query->where('category_id', $request->integer('category')));

        match ($request->input('sort')) {
            'oldest' => $courses->oldest(),
            'title' => $courses->orderBy('title'),
            default => $courses->latest(),
        };

        return response()->json([
            'courses' => $courses->paginate(12)->withQueryString(),
            'categories' => Category::whereIn('id', $request->user()->courses()->select('category_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
