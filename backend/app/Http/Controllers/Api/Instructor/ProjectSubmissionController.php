<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectSubmissionController extends Controller
{
    public function index(Request $request, Course $course)
    {
        abort_unless($course->instructor_id === $request->user()->id, 404);
        $submissions = DB::table('student_project_submissions as s')
            ->join('coding_projects as p', 'p.id', '=', 's.project_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('p.course_id', $course->id)
            ->select('s.id', 's.submission_url', 's.grade', 's.feedback', 's.reviewed_at', 's.updated_at', 'p.title as project_title', 'u.name as student_name')
            ->orderByDesc('s.updated_at')->get();
        return response()->json(['course' => $course->only(['id', 'title']), 'submissions' => $submissions]);
    }

    public function review(Request $request, Course $course, int $submission)
    {
        abort_unless($course->instructor_id === $request->user()->id, 404);
        $data = $request->validate(['grade' => 'required|integer|min:0|max:100', 'feedback' => 'nullable|string|max:5000', 'submission_url' => 'required|url|max:2048', 'updated_at' => 'required|date']);
        $row = DB::table('student_project_submissions')->where('id', $submission)
            ->whereIn('project_id', $course->codingProjects()->select('id'))->first();
        abort_unless($row, 404);
        abort_unless($row->submission_url === $data['submission_url'] && $row->updated_at === $data['updated_at'], 409, 'The student updated this submission. Reload before reviewing.');
        $updated = DB::table('student_project_submissions')->where('id', $row->id)->where('submission_url', $data['submission_url'])->where('updated_at', $data['updated_at'])
            ->update(['grade' => $data['grade'], 'feedback' => $data['feedback'] ?? null, 'reviewed_at' => now(), 'updated_at' => now()]);
        abort_unless($updated, 409, 'The student updated this submission. Reload before reviewing.');
        return response()->json(['message' => 'Review saved.']);
    }
}
