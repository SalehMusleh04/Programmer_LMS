<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\Request;

class StudentsController
{
    public function index(Request $request)
    {
        $request->validate([
            'course_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:120',
            'progress' => 'nullable|in:not_started,in_progress,completed',
            'sort' => 'nullable|in:newest,oldest,name,progress_high,progress_low',
            'page' => 'sometimes|integer|min:1',
        ]);

        $courses = $request->user()->courses()->orderBy('title')->get(['id', 'title']);
        $students = User::where('role', 'student')
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = "%{$request->search}%";
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });

        // Apply course and progress to the same enrollment, including in the detail rows.
        $filter = function ($query) use ($courses, $request) {
            $query->whereIn('enrollments.course_id', $courses->modelKeys())
                ->when($request->filled('course_id'), fn ($q) => $q->where('enrollments.course_id', $request->integer('course_id')));
            match ($request->progress) {
                'not_started' => $query->where('progress_percent', 0),
                'in_progress' => $query->whereBetween('progress_percent', [1, 99]),
                'completed' => $query->where('progress_percent', 100),
                default => null,
            };
        };
        $rows = Enrollment::query();
        $filter($rows);
        $summary = (clone $rows)->whereIn('user_id', (clone $students)->select('id'))
            ->selectRaw('COUNT(*) AS enrollments, AVG(progress_percent) AS mean_progress, SUM(CASE WHEN progress_percent = 100 THEN 1 ELSE 0 END) AS completed')
            ->first();

        $stats = $rows->groupBy('user_id')
            ->selectRaw('user_id, MAX(enrolled_at) AS last_enrolled, AVG(progress_percent) AS average_progress');
        $students->joinSub($stats, 'stats', 'stats.user_id', '=', 'users.id')
            ->select('users.id', 'name', 'email', 'avatar')
            ->with(['enrolledCourses' => function ($q) use ($filter) {
                $filter($q);
                $q->select('courses.id', 'title')->orderByDesc('enrollments.enrolled_at');
            }]);
        match ($request->sort) {
            'name' => $students->orderBy('name'),
            'oldest' => $students->orderBy('last_enrolled'),
            'progress_high' => $students->orderByDesc('average_progress'),
            'progress_low' => $students->orderBy('average_progress'),
            default => $students->orderByDesc('last_enrolled'),
        };

        return response()->json($students->orderBy('users.id')->paginate(15)->toArray() + [
            'courses' => $courses,
            'summary' => [
                'enrollments' => (int) $summary->enrollments,
                'completed' => (int) $summary->completed,
                'average_progress' => round((float) $summary->mean_progress, 1),
            ],
        ]);
    }
}
