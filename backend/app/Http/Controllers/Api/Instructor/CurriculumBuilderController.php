<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\CurriculumRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use App\Services\Instructor\CurriculumDeletionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CurriculumBuilderController extends Controller
{
    public function show(Course $course)
    {
        $this->editable($course);
        $course->load(['sections' => fn ($q) => $q->orderBy('order')->with(['lessons' => fn ($l) => $l->orderBy('order')])]);
        return response()->json($course);
    }

    public function storeSection(CurriculumRequest $request, Course $course)
    {
        $section = DB::transaction(function () use ($request, $course) {
            $lockedCourse = Course::query()->lockForUpdate()->findOrFail($course->id);
            $this->editable($lockedCourse);

            return $lockedCourse->sections()->create([
                'title' => trim($request->validated()['title']),
                'order' => (int) $lockedCourse->sections()->max('order') + 1,
            ]);
        });
        return response()->json($section->load('lessons'), 201);
    }

    public function updateSection(CurriculumRequest $request, Section $section)
    {
        $this->editable($section->course);
        $section->update(['title' => trim($request->validated()['title'])]);
        return response()->json($section->fresh()->load('lessons'));
    }

    public function destroySection(Section $section)
    {
        DB::transaction(function () use ($section) {
            $course = Course::query()->lockForUpdate()->findOrFail($section->course_id);
            $lockedSection = Section::query()->lockForUpdate()->findOrFail($section->id);

            $this->editable($course);
            abort_unless($lockedSection->course_id === $course->id, 404);
            app(CurriculumDeletionGuard::class)->assertSectionCanBeDeleted($lockedSection);
            $lockedSection->delete();
        });
        return response()->noContent();
    }

    public function reorderSections(Request $request, Course $course)
    {
        $this->editable($course); $ids = $request->validate(['section_ids' => ['required', 'array', 'min:1'], 'section_ids.*' => ['integer', 'distinct']])['section_ids'];
        abort_unless(count($ids) === $course->sections()->count() && ! $course->sections()->whereNotIn('id', $ids)->exists(), 422, 'The section order is invalid.');
        DB::transaction(fn () => collect($ids)->each(fn ($id, $index) => $course->sections()->whereKey($id)->update(['order' => $index])));
        return $this->show($course);
    }

    public function storeLesson(CurriculumRequest $request, Section $section)
    {
        $data = $request->validated();
        $lesson = DB::transaction(function () use ($section, $data) {
            $course = Course::query()->lockForUpdate()->findOrFail($section->course_id);
            $lockedSection = Section::query()->lockForUpdate()->findOrFail($section->id);

            $this->editable($course);
            abort_unless($lockedSection->course_id === $course->id, 404);

            return $lockedSection->lessons()->create([
                ...collect($data)->only(['title', 'type', 'video_url', 'content', 'duration'])->all(),
                'order' => (int) $lockedSection->lessons()->max('order') + 1,
            ]);
        });
        return response()->json($lesson, 201);
    }

    public function updateLesson(CurriculumRequest $request, Lesson $lesson)
    {
        $this->editable($lesson->section->course); $lesson->update(collect($request->validated())->only(['title', 'type', 'video_url', 'content', 'duration'])->all());
        return response()->json($lesson->fresh());
    }

    public function destroyLesson(Lesson $lesson)
    {
        $courseId = Section::query()->whereKey($lesson->section_id)->value('course_id');
        abort_if($courseId === null, 404);

        DB::transaction(function () use ($lesson, $courseId) {
            $course = Course::query()->lockForUpdate()->findOrFail($courseId);
            $lockedSection = Section::query()->lockForUpdate()->findOrFail($lesson->section_id);
            $lockedLesson = Lesson::query()->lockForUpdate()->findOrFail($lesson->id);

            $this->editable($course);
            abort_unless($lockedSection->course_id === $course->id && $lockedLesson->section_id === $lockedSection->id, 404);
            app(CurriculumDeletionGuard::class)->assertLessonCanBeDeleted($lockedLesson);
            $lockedLesson->delete();
        });
        return response()->noContent();
    }

    public function reorderLessons(Request $request, Section $section)
    {
        $this->editable($section->course); $ids = $request->validate(['lesson_ids' => ['required', 'array', 'min:1'], 'lesson_ids.*' => ['integer', 'distinct']])['lesson_ids'];
        abort_unless(count($ids) === $section->lessons()->count() && ! $section->lessons()->whereNotIn('id', $ids)->exists(), 422, 'The lesson order is invalid.');
        DB::transaction(fn () => collect($ids)->each(fn ($id, $index) => $section->lessons()->whereKey($id)->update(['order' => $index])));
        return $section->fresh()->load(['lessons' => fn ($q) => $q->orderBy('order')]);
    }

    private function editable(Course $course): void
    {
        abort_unless($course->instructor_id === request()->user()->id, 404);
        abort_if($course->status !== 'draft', 409, 'Published and archived courses require an approved revision before editing.');
    }
}
