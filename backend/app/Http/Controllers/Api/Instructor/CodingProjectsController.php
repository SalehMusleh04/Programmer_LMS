<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\CodingProjectRequest;
use App\Models\CodingProject;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\Instructor\CourseSubmissionGuard;
use App\Services\Instructor\CourseRevisionService;

class CodingProjectsController extends Controller
{
    public function index(Course $course)
    {
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $this->ensureOwner($canonical);
        $workspace = $revisions->readWorkspace($canonical);
        return response()->json(['course' => $revisions->present($canonical, $workspace), 'projects' => $workspace->codingProjects()->with(['section:id,title', 'lesson:id,title'])->latest()->get()]);
    }

    public function store(CodingProjectRequest $request, Course $course)
    {
        $data = $request->validated();
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $project = DB::transaction(function () use ($request, $canonical, $data, $revisions) {
            $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
            $lockedCourse = $revisions->editableWorkspace($lockedCanonical, $request->user());
            $this->editable($lockedCourse);
            $this->validatePlacement($data, $lockedCourse);

            return $lockedCourse->codingProjects()->create($data);
        });

        return response()->json($project->load(['section:id,title', 'lesson:id,title']), 201);
    }

    public function show(Course $course, CodingProject $project)
    {
        $revisions = app(CourseRevisionService::class); $canonical = $revisions->canonical($course); $this->ensureOwner($canonical); $workspace = $revisions->readWorkspace($canonical); abort_unless($project->course_id === $workspace->id, 404); return response()->json($project->load(['section:id,title', 'lesson:id,title']));
    }

    public function update(CodingProjectRequest $request, Course $course, CodingProject $project)
    {
        $data = $request->validated();
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $updated = DB::transaction(function () use ($request, $canonical, $project, $data, $revisions) {
            $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
            $lockedCourse = $revisions->editableWorkspace($lockedCanonical, $request->user());
            $this->editable($lockedCourse);
            $lockedProject = CodingProject::query()->where('course_id', $lockedCourse->id)->lockForUpdate()->findOrFail($project->id);
            $this->validatePlacement($data, $lockedCourse);
            $lockedProject->update($data);
            return $lockedProject->fresh();
        });
        return response()->json($updated->load(['section:id,title', 'lesson:id,title']));
    }

    public function destroy(Course $course, CodingProject $project)
    {
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $request = request();
        DB::transaction(function () use ($request, $canonical, $project, $revisions) {
            $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
            $lockedCourse = $revisions->editableWorkspace($lockedCanonical, $request->user());
            $this->editable($lockedCourse);
            CodingProject::query()->where('course_id', $lockedCourse->id)->lockForUpdate()->findOrFail($project->id)->delete();
        });
        return response()->noContent();
    }

    private function ensureOwner(Course $course): void { abort_unless($course->instructor_id === request()->user()->id, 404); }
    private function editable(Course $course): void { $this->ensureOwner($course); app(CourseSubmissionGuard::class)->assertEditable($course); }
    private function validatePlacement(array $data, Course $course): void
    {
        if (! empty($data['section_id'])) abort_unless($course->sections()->whereKey($data['section_id'])->exists(), 422, 'The section does not belong to this course.');
        if (! empty($data['lesson_id'])) abort_unless($course->lessons()->whereKey($data['lesson_id'])->exists(), 422, 'The lesson does not belong to this course.');
    }
}
