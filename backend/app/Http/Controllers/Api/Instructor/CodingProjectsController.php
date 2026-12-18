<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\CodingProjectRequest;
use App\Models\CodingProject;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CodingProjectsController extends Controller
{
    public function index(Course $course)
    {
        $this->editable($course);
        return response()->json(['course' => $course->only(['id', 'title', 'status']), 'projects' => $course->codingProjects()->with(['section:id,title', 'lesson:id,title'])->latest()->get()]);
    }

    public function store(CodingProjectRequest $request, Course $course)
    {
        $data = $request->validated();
        $project = DB::transaction(function () use ($request, $course, $data) {
            $lockedCourse = Course::query()->lockForUpdate()->findOrFail($course->id);
            $this->editable($lockedCourse);
            $this->validatePlacement($data, $lockedCourse);

            return $lockedCourse->codingProjects()->create($data);
        });

        return response()->json($project->load(['section:id,title', 'lesson:id,title']), 201);
    }

    public function show(Course $course, CodingProject $project)
    {
        $this->owns($course, $project); return response()->json($project->load(['section:id,title', 'lesson:id,title']));
    }

    public function update(CodingProjectRequest $request, Course $course, CodingProject $project)
    {
        $this->owns($course, $project); $data = $request->validated(); $this->validatePlacement($data, $course); $project->update($data);
        return response()->json($project->fresh()->load(['section:id,title', 'lesson:id,title']));
    }

    public function destroy(Course $course, CodingProject $project)
    {
        $this->owns($course, $project); $project->delete(); return response()->noContent();
    }

    private function owns(Course $course, CodingProject $project): void { $this->editable($course); abort_unless($project->course_id === $course->id, 404); }
    private function editable(Course $course): void { abort_unless($course->instructor_id === request()->user()->id, 404); abort_if($course->status !== 'draft', 409, 'Published and archived courses require an approved revision.'); }
    private function validatePlacement(array $data, Course $course): void
    {
        if (! empty($data['section_id'])) abort_unless($course->sections()->whereKey($data['section_id'])->exists(), 422, 'The section does not belong to this course.');
        if (! empty($data['lesson_id'])) abort_unless($course->lessons()->whereKey($data['lesson_id'])->exists(), 422, 'The lesson does not belong to this course.');
    }
}
