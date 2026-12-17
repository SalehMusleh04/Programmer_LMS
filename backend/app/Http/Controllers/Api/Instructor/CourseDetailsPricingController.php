<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\CourseDetailsPricingRequest;
use App\Models\Course;

class CourseDetailsPricingController extends Controller
{
    public function show(Course $course)
    {
        $this->ensureOwner($course);

        return response()->json($course->load('category:id,name', 'sections.lessons'));
    }

    public function store(CourseDetailsPricingRequest $request)
    {
        $course = $request->user()->courses()->create([
            ...$request->validated(),
            'status' => 'draft',
        ]);

        return response()->json($course->load('category:id,name'), 201);
    }

    public function update(CourseDetailsPricingRequest $request, Course $course)
    {
        $this->ensureOwner($course);
        abort_if($course->status !== 'draft', 409, 'Published courses require an approved revision before editing.');

        $course->update($request->validated());

        return response()->json($course->fresh()->load('category:id,name'));
    }

    private function ensureOwner(Course $course): void
    {
        abort_unless($course->instructor_id === request()->user()->id, 404);
    }
}
