<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\CurriculumRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Services\Instructor\CurriculumDeletionGuard;
use App\Services\Instructor\CourseSubmissionGuard;
use App\Services\Instructor\CourseRevisionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CurriculumBuilderController extends Controller
{
    public function show(Course $course)
    {
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $this->owned($canonical);
        $workspace = $revisions->readWorkspace($canonical);
        $workspace->load(['sections' => fn ($q) => $q->orderBy('order')->with(['lessons' => fn ($l) => $l->orderBy('order')])]);
        return response()->json($revisions->present($canonical, $workspace));
    }

    public function storeSection(CurriculumRequest $request, Course $course)
    {
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $section = DB::transaction(function () use ($request, $canonical, $revisions) {
            $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
            $lockedCourse = $revisions->editableWorkspace($lockedCanonical, $request->user());
            $this->editable($lockedCourse);

            $section = $lockedCourse->sections()->create([
                'title' => trim($request->validated()['title']),
                'order' => (int) $lockedCourse->sections()->max('order') + 1,
            ]);
            if (Schema::hasColumn('sections', 'original_section_id')) {
                $section->update(['original_section_id' => $section->id]);
            }
            return $section;
        });
        return response()->json($section->load('lessons'), 201);
    }

    public function updateSection(CurriculumRequest $request, Section $section)
    {
        $updated = DB::transaction(function () use ($request, $section) {
            $course = $this->lockEditableWorkspace($section->course_id);
            $lockedSection = Section::query()->where('course_id', $course->id)->lockForUpdate()->findOrFail($section->id);
            $lockedSection->update(['title' => trim($request->validated()['title'])]);
            return $lockedSection->fresh();
        });
        return response()->json($updated->load('lessons'));
    }

    public function destroySection(Section $section)
    {
        DB::transaction(function () use ($section) {
            $course = $this->lockEditableWorkspace($section->course_id);
            $lockedSection = Section::query()->lockForUpdate()->findOrFail($section->id);
            abort_unless($lockedSection->course_id === $course->id, 404);
            app(CurriculumDeletionGuard::class)->assertSectionCanBeDeleted($lockedSection);
            $lockedSection->delete();
        });
        return response()->noContent();
    }

    public function reorderSections(Request $request, Course $course)
    {
        $ids = $request->validate(['section_ids' => ['required', 'array', 'min:1'], 'section_ids.*' => ['integer', 'distinct']])['section_ids'];
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        DB::transaction(function () use ($ids, $canonical, $request, $revisions) {
            $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
            $lockedCourse = $revisions->editableWorkspace($lockedCanonical, $request->user());
            $this->editable($lockedCourse);
            abort_unless(count($ids) === $lockedCourse->sections()->count() && ! $lockedCourse->sections()->whereNotIn('id', $ids)->exists(), 422, 'The section order is invalid.');
            collect($ids)->each(fn ($id, $index) => $lockedCourse->sections()->whereKey($id)->update(['order' => $index]));
        });
        return $this->show($canonical);
    }

    public function storeLesson(CurriculumRequest $request, Section $section)
    {
        $data = $request->validated();
        $lesson = DB::transaction(function () use ($section, $data) {
            $course = $this->lockEditableWorkspace($section->course_id);
            $lockedSection = Section::query()->lockForUpdate()->findOrFail($section->id);
            abort_unless($lockedSection->course_id === $course->id, 404);

            $lesson = $lockedSection->lessons()->create([
                ...collect($data)->only(['title', 'type', 'video_url', 'content', 'duration'])->all(),
                'order' => (int) $lockedSection->lessons()->max('order') + 1,
            ]);
            if (Schema::hasColumn('lessons', 'original_lesson_id')) {
                $lesson->update(['original_lesson_id' => $lesson->id]);
            }
            return $lesson;
        });
        return response()->json($lesson, 201);
    }

    public function updateLesson(CurriculumRequest $request, Lesson $lesson)
    {
        $updated = DB::transaction(function () use ($request, $lesson) {
            $courseId = Section::query()->whereKey($lesson->section_id)->value('course_id');
            abort_if($courseId === null, 404);
            $course = $this->lockEditableWorkspace((int) $courseId);
            $lockedLesson = Lesson::query()->whereHas('section', fn ($query) => $query->where('course_id', $course->id))
                ->lockForUpdate()->findOrFail($lesson->id);
            $lockedLesson->update(collect($request->validated())->only(['title', 'type', 'video_url', 'content', 'duration'])->all());
            return $lockedLesson->fresh();
        });
        return response()->json($updated);
    }

    public function destroyLesson(Lesson $lesson)
    {
        $courseId = Section::query()->whereKey($lesson->section_id)->value('course_id');
        abort_if($courseId === null, 404);

        DB::transaction(function () use ($lesson, $courseId) {
            $course = $this->lockEditableWorkspace((int) $courseId);
            $lockedSection = Section::query()->lockForUpdate()->findOrFail($lesson->section_id);
            $lockedLesson = Lesson::query()->lockForUpdate()->findOrFail($lesson->id);
            abort_unless($lockedSection->course_id === $course->id && $lockedLesson->section_id === $lockedSection->id, 404);
            app(CurriculumDeletionGuard::class)->assertLessonCanBeDeleted($lockedLesson);
            $lockedLesson->delete();
        });
        return response()->noContent();
    }

    public function reorderLessons(Request $request, Section $section)
    {
        $ids = $request->validate(['lesson_ids' => ['required', 'array', 'min:1'], 'lesson_ids.*' => ['integer', 'distinct']])['lesson_ids'];
        DB::transaction(function () use ($ids, $section) {
            $courseId = Section::query()->whereKey($section->id)->value('course_id');
            abort_if($courseId === null, 404);
            $course = $this->lockEditableWorkspace((int) $courseId);
            $lockedSection = Section::query()->where('course_id', $course->id)->lockForUpdate()->findOrFail($section->id);
            abort_unless(count($ids) === $lockedSection->lessons()->count() && ! $lockedSection->lessons()->whereNotIn('id', $ids)->exists(), 422, 'The lesson order is invalid.');
            collect($ids)->each(fn ($id, $index) => $lockedSection->lessons()->whereKey($id)->update(['order' => $index]));
        });
        return $section->fresh()->load(['lessons' => fn ($q) => $q->orderBy('order')]);
    }

    private function editable(Course $course): void
    {
        $this->owned($course);
        app(CourseSubmissionGuard::class)->assertEditable($course);
    }

    private function lockEditableWorkspace(int $courseId): Course
    {
        $target = Course::query()->findOrFail($courseId);
        $canonicalId = $target->canonical_course_id ?? $target->id;
        $canonical = Course::query()->lockForUpdate()->findOrFail($canonicalId);
        $workspace = app(CourseRevisionService::class)->editableWorkspace($canonical, request()->user());
        abort_unless($workspace->id === $courseId, 404);
        $workspace = Course::query()->lockForUpdate()->findOrFail($workspace->id);
        $this->editable($workspace);

        return $workspace;
    }

    private function owned(Course $course): void
    {
        abort_unless($course->instructor_id === request()->user()->id, 404);
    }
}
