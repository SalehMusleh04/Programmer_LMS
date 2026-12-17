<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Request;

class InstructorPortalController extends Controller
{
    private function courses(Request $request)
    {
        return $request->user()->courses()
            ->with('category:id,name')
            ->withCount('enrollments')
            ->withAvg('reviews', 'rating')
            ->withCount(['payments as paid_sales' => fn ($q) => $q->where('status', 'paid')]);
    }

    public function dashboard(Request $request)
    {
        $user = $request->user();
        $owned = $user->courses()->select('courses.id');
        $counts = $user->courses()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $sales = Payment::whereIn('course_id', $owned)->where('status', 'paid')
            ->selectRaw('upper(currency) as currency, sum(amount) as gross, count(*) as sales')
            ->groupByRaw('upper(currency)')->orderBy('currency')->get();
        $enrollments = Enrollment::whereIn('course_id', $owned);

        return response()->json([
            'instructor' => $user->only('id', 'name'),
            'total' => $counts->sum(),
            'published' => (int) ($counts['published'] ?? 0),
            'draft' => (int) ($counts['draft'] ?? 0),
            'students' => (clone $enrollments)->distinct()->count('user_id'),
            'sales' => $sales,
            'recent' => $this->courses($request)->latest()->orderByDesc('id')->limit(4)->get(),
            'activity' => $enrollments->join('courses', 'courses.id', '=', 'enrollments.course_id')
                ->latest('enrolled_at')->orderByDesc('enrollments.id')->limit(4)->get(['courses.title', 'enrolled_at']),
        ]);
    }

    public function index(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|max:150',
            'status' => 'nullable|in:draft,published',
            'category' => 'nullable|integer|min:1',
            'sort' => 'nullable|in:newest,oldest,title',
            'page' => 'nullable|integer|min:1',
        ]);
        $courses = $this->courses($request);
        if ($request->filled('search')) {
            $courses->where('title', 'like', '%'.$request->input('search').'%');
        }
        foreach (['status' => 'status', 'category' => 'category_id'] as $filter => $column) {
            if ($request->filled($filter)) {
                $courses->where($column, $request->input($filter));
            }
        }
        match ($request->input('sort')) {
            'oldest' => $courses->oldest(),
            'title' => $courses->orderBy('title'),
            default => $courses->latest(),
        };

        return response()->json([
            'courses' => $courses->orderBy('id')->paginate(12),
            'categories' => Category::whereIn('id', $request->user()->courses()->select('category_id'))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
