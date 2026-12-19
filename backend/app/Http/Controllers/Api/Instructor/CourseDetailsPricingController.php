<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\HomeController;
use App\Http\Requests\Instructor\CourseDetailsPricingRequest;
use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\Instructor\CurriculumDeletionGuard;
use App\Services\Instructor\CourseSubmissionGuard;
use App\Services\Instructor\CourseRevisionService;
use Illuminate\Support\Facades\Schema;

class CourseDetailsPricingController extends Controller
{
    public function show(Course $course)
    {
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $this->ensureOwner($canonical);
        $workspace = $revisions->readWorkspace($canonical)->load('category:id,name', 'sections.lessons');

        return response()->json($this->withThumbnailUrl($revisions->present($canonical, $workspace)));
    }

    public function store(CourseDetailsPricingRequest $request)
    {
        $validated = $request->validated();
        $sections = $validated['sections'] ?? [];
        $data = collect($validated)->except(['title', 'sections'])->filter(fn ($value) => $value !== null && $value !== '')->all();
        $course = DB::transaction(function () use ($request, $validated, $data, $sections) {
            $course = $request->user()->courses()->create([
                'title' => trim($validated['title']),
                ...$data,
                'status' => 'draft',
            ]);

            foreach ($sections as $sectionIndex => $sectionData) {
                $section = $course->sections()->create([
                    'title' => trim($sectionData['title']),
                    'order' => $sectionIndex + 1,
                ]);

                foreach (($sectionData['lessons'] ?? []) as $lessonIndex => $lessonData) {
                    $section->lessons()->create([
                        'title' => trim($lessonData['title']),
                        'type' => $lessonData['type'],
                        'video_url' => $lessonData['type'] === 'video' ? $lessonData['video_url'] : null,
                        'content' => $lessonData['type'] === 'reading' ? ($lessonData['content'] ?? null) : null,
                        'duration' => $lessonData['duration'] ?? null,
                        'order' => $lessonIndex + 1,
                    ]);
                }
            }

            return $course;
        });

        $course->load('category:id,name', 'sections.lessons');
        $course->setAttribute('thumbnail_url', HomeController::fileUrl($course->thumbnail));
        return response()->json($course, 201);
    }

    public function update(CourseDetailsPricingRequest $request, Course $course)
    {
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $data = $request->validated();
        if (array_key_exists('title', $data)) $data['title'] = trim($data['title']);
        $workspace = DB::transaction(function () use ($request, $canonical, $data, $revisions) {
            $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
            $this->ensureOwner($lockedCanonical);
            $editable = $revisions->editableWorkspace($lockedCanonical, $request->user());
            $lockedWorkspace = Course::query()->lockForUpdate()->findOrFail($editable->id);
            app(CourseSubmissionGuard::class)->assertEditable($lockedWorkspace);
            $lockedWorkspace->update($data);
            return $lockedWorkspace;
        });

        return response()->json($this->withThumbnailUrl($revisions->present($canonical, $workspace->fresh()->load('category:id,name'))));
    }

    public function destroy(Course $course)
    {
        $thumbnail = DB::transaction(function () use ($course) {
            $lockedCourse = Course::query()->lockForUpdate()->findOrFail($course->id);
            $this->ensureOwner($lockedCourse);
            abort_if($lockedCourse->canonical_course_id !== null, 409, 'Revision snapshots are retained as immutable course history.');
            abort_if($lockedCourse->status !== 'draft', 409, 'Published and archived courses cannot be deleted. Archive published courses to preserve lifetime access.');
            abort_if(Schema::hasTable('course_submissions') && $lockedCourse->submissions()->exists(), 409, 'Submitted courses retain their review history and cannot be deleted.');
            abort_if(Schema::hasTable('course_versions') && ($lockedCourse->versions()->exists() || $lockedCourse->activeVersion()->exists()), 409, 'Courses with version history cannot be deleted. Archive the course to preserve learner and review history.');

            $sectionIds = $lockedCourse->sections()
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');
            $lessonIds = Lesson::query()
                ->whereIn('section_id', $sectionIds->isEmpty() ? [-1] : $sectionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            app(CurriculumDeletionGuard::class)->assertCourseCanBeDeleted($lockedCourse, $sectionIds, $lessonIds);

            $thumbnail = $lockedCourse->thumbnail;
            $lockedCourse->delete();

            return $thumbnail;
        });

        if ($thumbnail && ! str_starts_with($thumbnail, 'http') && ! Course::query()->where('thumbnail', $thumbnail)->exists()) Storage::disk('public')->delete($thumbnail);
        return response()->noContent();
    }

    public function archive(Course $course)
    {
        $this->ensureOwner($course);
        abort_if($course->status !== 'published', 409, 'Only published courses can be archived.');
        $course->update(['status' => 'archived']);
        return response()->json($course->fresh());
    }

    public function uploadThumbnail(Request $request, Course $course)
    {
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $this->ensureOwner($canonical);
        $request->validate(['thumbnail' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072']]);
        $path = null;
        try {
            [$old, $path] = DB::transaction(function () use ($request, $canonical, $revisions, &$path) {
                $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
                $this->ensureOwner($lockedCanonical);
                $editable = $revisions->editableWorkspace($lockedCanonical, $request->user());
                $lockedCourse = Course::query()->lockForUpdate()->findOrFail($editable->id);
                app(CourseSubmissionGuard::class)->assertEditable($lockedCourse);
                $old = $lockedCourse->thumbnail;
                $path = $request->file('thumbnail')->store('courses/thumbnails', 'public');
                abort_unless($path && Storage::disk('public')->exists($path), 500, 'The uploaded thumbnail could not be stored.');
                $lockedCourse->update(['thumbnail' => $path]);
                return [$old, $path];
            });
        } catch (\Throwable $error) {
            if ($path) Storage::disk('public')->delete($path);
            throw $error;
        }
        if ($old && ! str_starts_with($old, 'http') && ! Course::where('thumbnail', $old)->exists()) Storage::disk('public')->delete($old);
        return response()->json(['thumbnail' => $path, 'url' => HomeController::fileUrl($path)]);
    }

    private function withThumbnailUrl(array $course): array
    {
        $course['thumbnail_url'] = HomeController::fileUrl($course['thumbnail'] ?? null);
        return $course;
    }

    private function ensureOwner(Course $course): void
    {
        abort_unless($course->instructor_id === request()->user()->id, 404);
    }
}
