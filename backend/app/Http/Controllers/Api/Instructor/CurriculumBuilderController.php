<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\CurriculumRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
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
        $this->editable($course);
        $section = DB::transaction(fn () => $course->sections()->create(['title' => trim($request->validated()['title']), 'order' => (int) $course->sections()->max('order') + 1]));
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
        $this->editable($section->course);
        abort_if($section->lessons()->exists(), 409, 'Move or remove the lessons before deleting this section.');
        $section->delete();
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
        $this->editable($section->course); $data = $request->validated();
        $lesson = DB::transaction(fn () => $section->lessons()->create([...collect($data)->only(['title', 'type', 'video_url', 'content', 'duration'])->all(), 'order' => (int) $section->lessons()->max('order') + 1]));
        return response()->json($lesson, 201);
    }

    public function updateLesson(CurriculumRequest $request, Lesson $lesson)
    {
        $this->editable($lesson->section->course); $lesson->update(collect($request->validated())->only(['title', 'type', 'video_url', 'content', 'duration'])->all());
        return response()->json($lesson->fresh());
    }

    public function destroyLesson(Lesson $lesson)
    {
        $this->editable($lesson->section->course);
        abort_if($lesson->progress()->exists() || $lesson->quizzes()->whereHas('attempts')->exists(), 409, 'This lesson has learning or assessment history and cannot be deleted.');
        $lesson->delete(); return response()->noContent();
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
