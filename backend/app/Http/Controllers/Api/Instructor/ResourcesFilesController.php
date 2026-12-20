<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Requests\Instructor\ResourcesFilesRequest;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Enrollment;
use App\Services\Instructor\CourseRevisionService;
use App\Services\Instructor\CourseSubmissionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ResourcesFilesController
{
    private function access(Course $course): Course
    {
        $user = request()->user();
        abort_unless($user && $user->status === 'active', 404);
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);

        if ($user->isInstructor()) {
            abort_unless($canonical->instructor_id === $user->id, 404);
            return $canonical;
        }

        abort_unless($user->isStudent() && ! $course->canonical_course_id, 404);
        abort_unless(in_array($canonical->status, ['published', 'archived'], true), 404);
        Enrollment::query()->where('user_id', $user->id)->where('course_id', $canonical->id)->firstOrFail();

        return $canonical;
    }

    private function studentWorkspace(Course $canonical): Course
    {
        $enrollment = Enrollment::query()->where('course_id', $canonical->id)
            ->where('user_id', request()->user()->id)->with('courseVersion.versionCourse')->firstOrFail();

        return $enrollment->courseVersion?->versionCourse
            ?? $canonical->activeVersion?->versionCourse
            ?? $canonical;
    }

    private function workspace(Course $canonical): Course
    {
        if (request()->user()->isStudent()) {
            return $this->studentWorkspace($canonical);
        }

        return app(CourseRevisionService::class)->readWorkspace($canonical);
    }

    public function index(Course $course)
    {
        $canonical = $this->access($course);
        $workspace = $this->workspace($canonical);
        $courseData = request()->user()->isInstructor()
            ? app(CourseRevisionService::class)->present($canonical, $workspace)
            : $workspace->only('id', 'title', 'status');

        $resources = CourseResource::query()->where('course_id', $workspace->id)->latest('id')->get();
        $resources->each(fn (CourseResource $resource) => $resource->setAttribute(
            'file_available',
            (bool) ($resource->storage_key && Storage::disk('course_materials')->exists($resource->storage_key))
        ));

        return [
            'course' => $courseData,
            'sections' => $workspace->sections()->with('lessons:id,title,section_id')->get(['id', 'title']),
            'resources' => $resources,
        ];
    }

    public function show(Course $course, CourseResource $resource)
    {
        $canonical = $this->access($course);
        $workspace = $this->workspace($canonical);
        abort_unless($resource->course_id === $workspace->id, 404);

        return $resource;
    }

    public function download(Course $course, CourseResource $resource)
    {
        $this->show($course, $resource);
        abort_unless($resource->storage_key && Storage::disk('course_materials')->exists($resource->storage_key), 404);

        return Storage::disk('course_materials')->download($resource->storage_key, $resource->filename, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function editable(Course $workspace): void
    {
        abort_unless(request()->user()->isInstructor(), 403);
        app(CourseSubmissionGuard::class)->assertEditable($workspace);
        abort_unless(! $workspace->enrollments()->exists() && ! $workspace->payments()->exists(), 409, 'Only an isolated draft revision can change course materials.');
    }

    public function save(ResourcesFilesRequest $request, Course $course, ?CourseResource $resource = null)
    {
        $disk = Storage::disk('course_materials');
        $new = $old = null;
        try {
            $saved = DB::transaction(function () use ($request, $course, $resource, $disk, &$new, &$old) {
                $revisions = app(CourseRevisionService::class);
                $canonical = $revisions->canonical($course);
                $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
                abort_unless($lockedCanonical->instructor_id === $request->user()->id, 404);
                $workspace = $revisions->editableWorkspace($lockedCanonical, $request->user());
                $workspace = Course::query()->lockForUpdate()->findOrFail($workspace->id);
                $this->editable($workspace);

                $row = $resource
                    ? CourseResource::query()->where('course_id', $workspace->id)->lockForUpdate()->findOrFail($resource->id)
                    : new CourseResource;
                $row->course_id = $workspace->id;
                $row->fill($request->safe()->except(['file', 'kind']));
                if ($row->section_id) {
                    abort_unless($workspace->sections()->whereKey($row->section_id)->exists(), 422, 'Choose a section in this course revision.');
                }
                if ($row->lesson_id) {
                    abort_unless($row->section_id && $workspace->lessons()->whereKey($row->lesson_id)->where('lessons.section_id', $row->section_id)->exists(), 422, 'Choose a lesson in the selected section.');
                }

                if ($upload = $request->file('file')) {
                    $new = (string) Str::uuid();
                    if (! $disk->putFileAs('', $upload, $new)) {
                        throw new \RuntimeException('The resource file could not be stored.');
                    }
                    $old = $row->storage_key;
                    $row->storage_key = $new;
                    $row->filename = $upload->getClientOriginalName();
                    $row->bytes = $upload->getSize();
                }
                $row->save();

                return $row;
            });
        } catch (\Throwable $error) {
            if ($new) $disk->delete($new);
            throw $error;
        }

        if ($old) $disk->delete($old);
        $saved->setAttribute('file_available', (bool) ($saved->storage_key && $disk->exists($saved->storage_key)));

        return response()->json($saved, $resource ? 200 : 201);
    }

    public function destroy(Course $course, CourseResource $resource)
    {
        $key = DB::transaction(function () use ($course, $resource) {
            $revisions = app(CourseRevisionService::class);
            $canonical = $revisions->canonical($course);
            $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
            abort_unless($lockedCanonical->instructor_id === request()->user()->id, 404);
            $workspace = $revisions->editableWorkspace($lockedCanonical, request()->user());
            $workspace = Course::query()->lockForUpdate()->findOrFail($workspace->id);
            $this->editable($workspace);
            $row = CourseResource::query()->where('course_id', $workspace->id)->lockForUpdate()->findOrFail($resource->id);
            $key = $row->storage_key;
            $row->delete();

            return $key;
        });
        if ($key) Storage::disk('course_materials')->delete($key);

        return response()->noContent();
    }
}
