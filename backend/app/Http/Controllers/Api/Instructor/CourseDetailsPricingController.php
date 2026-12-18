<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\CourseDetailsPricingRequest;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CourseDetailsPricingController extends Controller
{
    public function show(Course $course)
    {
        $this->ensureOwner($course);

        return response()->json($course->load('category:id,name', 'sections.lessons'));
    }

    public function store(CourseDetailsPricingRequest $request)
    {
        $data = collect($request->validated())->except('title')->filter(fn ($value) => $value !== null && $value !== '')->all();
        $course = $request->user()->courses()->create([
            'title' => trim($request->validated()['title']),
            ...$data,
            'status' => 'draft',
        ]);

        return response()->json($course->load('category:id,name'), 201);
    }

    public function update(CourseDetailsPricingRequest $request, Course $course)
    {
        $this->ensureOwner($course);
        abort_if($course->status !== 'draft', 409, 'Published courses require an approved revision before editing.');

        $data = $request->validated();
        if (array_key_exists('title', $data)) $data['title'] = trim($data['title']);
        $course->update($data);

        return response()->json($course->fresh()->load('category:id,name'));
    }

    public function destroy(Course $course)
    {
        $this->ensureOwner($course);
        abort_if($course->status !== 'draft' || $course->enrollments()->exists() || $course->payments()->exists(), 409, 'This course is protected and cannot be deleted.');
        $thumbnail = $course->thumbnail;
        $course->delete();
        if ($thumbnail && ! str_starts_with($thumbnail, 'http')) Storage::disk('public')->delete($thumbnail);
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
        $this->ensureOwner($course);
        abort_if($course->status !== 'draft', 409, 'Published courses require an approved revision.');
        $request->validate(['thumbnail' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072']]);
        $old = $course->thumbnail;
        $path = $request->file('thumbnail')->store('courses/thumbnails', 'public');
        $course->update(['thumbnail' => $path]);
        if ($old && ! str_starts_with($old, 'http')) Storage::disk('public')->delete($old);
        return response()->json(['thumbnail' => $path, 'url' => Storage::disk('public')->url($path)]);
    }

    private function ensureOwner(Course $course): void
    {
        abort_unless($course->instructor_id === request()->user()->id, 404);
    }
}
