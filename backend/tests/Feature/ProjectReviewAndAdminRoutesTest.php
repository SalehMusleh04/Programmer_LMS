<?php

namespace Tests\Feature;

use App\Models\{CodingProject, Course, User};
use Database\Seeders\RaghadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectReviewAndAdminRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_user_routes_require_admin_and_support_ban_and_unban(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->getJson('/api/admin/users')->assertUnauthorized();
        Sanctum::actingAs($student);
        $this->getJson('/api/admin/users')->assertForbidden();
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/users')->assertOk()->assertJsonFragment(['id' => $student->id]);
        $this->patchJson("/api/admin/users/{$student->id}/ban")->assertOk()->assertJsonPath('data.status', 'banned');
        $this->patchJson("/api/admin/users/{$student->id}/unban")->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_instructor_reviews_submission_and_student_can_see_result(): void
    {
        $this->seed(RaghadSeeder::class);
        $course = Course::where('title', 'Web Development Fundamentals')->firstOrFail();
        $student = User::where('email', 'raghad.student@example.com')->firstOrFail();
        $instructor = User::findOrFail($course->instructor_id);
        $project = CodingProject::create(['course_id' => $course->id, 'title' => 'Practice']);
        Sanctum::actingAs($student);
        $this->postJson("/api/courses/{$course->id}/projects/{$project->id}/submission", ['submission_url' => 'https://example.com/solution'])->assertOk();
        $submission = DB::table('student_project_submissions')->where('project_id', $project->id)->first();
        $url = "/api/instructor/courses/{$course->id}/submissions";
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'instructor', 'status' => 'active']));
        $this->getJson($url)->assertNotFound();
        Sanctum::actingAs($instructor);
        $this->getJson($url)->assertOk()->assertJsonFragment(['student_name' => $student->name]);
        $this->patchJson("{$url}/{$submission->id}", ['grade' => 101, 'submission_url' => $submission->submission_url, 'updated_at' => $submission->updated_at])->assertUnprocessable();
        $this->patchJson("{$url}/{$submission->id}", ['grade' => 85, 'feedback' => 'Good work', 'submission_url' => $submission->submission_url, 'updated_at' => $submission->updated_at])->assertOk();
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/{$course->id}/player")->assertJsonFragment(['grade' => 85, 'feedback' => 'Good work']);
        $this->postJson("/api/courses/{$course->id}/projects/{$project->id}/submission", ['submission_url' => 'https://example.com/new'])->assertOk();
        $this->getJson("/api/courses/{$course->id}/player")->assertJsonFragment(['grade' => null, 'feedback' => null]);
    }
}
