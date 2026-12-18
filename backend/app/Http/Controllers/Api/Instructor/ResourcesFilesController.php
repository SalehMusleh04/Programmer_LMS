<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Requests\Instructor\ResourcesFilesRequest;
use App\Models\Course;
use App\Models\CourseResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ResourcesFilesController
{
    private function access(Course $course): void
    {
        $user = request()->user();
        $allowed = $user->isInstructor()
            ? $course->instructor_id === $user->id
            : $user->isStudent() && in_array($course->status, ['published','archived'], true)
                && $course->enrollments()->where('user_id', $user->id)->exists();
        abort_unless($allowed && $user->status === 'active', 404);
    }

    public function index(Course $course)
    {
        $this->access($course);
        return [
            'course' => $course->only('id','title','status'),
            'sections' => $course->sections()->with('lessons:id,title,section_id')->get(['id','title']),
            'resources' => CourseResource::where('course_id', $course->id)->latest('id')->get(),
        ];
    }

    public function show(Course $course, CourseResource $resource)
    {
        $this->access($course);
        abort_unless($resource->course_id === $course->id, 404);
        return $resource;
    }

    public function download(Course $course, CourseResource $resource)
    {
        $this->show($course, $resource);
        abort_unless($resource->storage_key && Storage::disk('course_materials')->exists($resource->storage_key), 404);
        return Storage::disk('course_materials')->download($resource->storage_key, $resource->filename, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function editable(Course $course): void
    {
        $this->access($course);
        abort_unless(request()->user()->isInstructor(), 403);
        abort_unless($course->status === 'draft' && !$course->enrollments()->exists() && !$course->payments()->exists(), 409, 'Only drafts without purchase or enrollment history can change materials.');
    }

    public function save(ResourcesFilesRequest $request, Course $course, ?CourseResource $resource = null)
    {
        $disk = Storage::disk('course_materials');
        $new = $old = null;
        try {
            $saved = DB::transaction(function () use ($request, $course, $resource, $disk, &$new, &$old) {
                $this->editable(Course::lockForUpdate()->findOrFail($course->id));
                $row = $resource ? CourseResource::where('course_id', $course->id)->lockForUpdate()->findOrFail($resource->id) : new CourseResource;
                $row->course_id = $course->id;
                $row->fill($request->safe()->except(['file','kind']));
                if ($row->lesson_id) {
                    abort_unless($course->lessons()->whereKey($row->lesson_id)->where('lessons.section_id', $row->section_id)->exists(), 422, 'Choose a lesson in the selected section.');
                }
                if ($upload = $request->file('file')) {
                    $new = (string) Str::uuid();
                    $disk->putFileAs('', $upload, $new);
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
        return response()->json($saved, $resource ? 200 : 201);
    }

    public function destroy(Course $course, CourseResource $resource)
    {
        $key = DB::transaction(function () use ($course, $resource) {
            $this->editable(Course::lockForUpdate()->findOrFail($course->id));
            $row = CourseResource::where('course_id', $course->id)->lockForUpdate()->findOrFail($resource->id);
            $row->delete();
            return $row->storage_key;
        });
        if ($key) Storage::disk('course_materials')->delete($key);
        return response()->noContent();
    }
}
