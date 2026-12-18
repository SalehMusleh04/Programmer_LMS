<?php

namespace Tests\Feature;

use App\Models\{Course, Enrollment, User};
use Database\Seeders\RaghadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompletedCourseReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_students_who_completed_a_course_can_review_it_and_its_instructor(): void
    {
        $this->seed(RaghadSeeder::class);
        $student = User::where('email', 'raghad.student@example.com')->firstOrFail();
        $course = Course::where('title', 'Web Development Fundamentals')->firstOrFail();
        Sanctum::actingAs($student);
        foreach (["/api/courses/{$course->id}/reviews", "/api/instructors/{$course->instructor_id}/reviews"] as $url) {
            $this->getJson($url)->assertOk()->assertJsonPath('can_review', false);
            $this->postJson($url, ['rating' => 5])->assertForbidden();
        }
        Enrollment::where('user_id', $student->id)->where('course_id', $course->id)->update(['progress_percent' => 100, 'completed_at' => now()]);
        foreach (["/api/courses/{$course->id}/reviews", "/api/instructors/{$course->instructor_id}/reviews"] as $url) {
            $this->getJson($url)->assertOk()->assertJsonPath('can_review', true);
            $this->postJson($url, ['rating' => 5])->assertCreated();
        }
    }
}
