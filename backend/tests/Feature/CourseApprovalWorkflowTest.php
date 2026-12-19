<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;
    private User $admin;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'programming-'.Str::lower(Str::random(8))]);
        $this->course = Course::create([
            'instructor_id' => $this->instructor->id,
            'category_id' => $category->id,
            'title' => 'Secure Laravel APIs',
            'description' => 'Build and secure production APIs with Laravel.',
            'thumbnail' => 'course-thumbnails/test.png',
            'price' => '49.99',
            'level' => 'intermediate',
            'status' => 'draft',
        ]);
        Storage::disk('public')->put('course-thumbnails/test.png', 'fake-image');
        $section = Section::create(['course_id' => $this->course->id, 'title' => 'Getting started', 'order' => 0]);
        Lesson::create([
            'section_id' => $section->id,
            'title' => 'API foundations',
            'type' => 'video',
            'video_url' => 'https://www.youtube.com/watch?v=AbCdEfGh123',
            'duration' => 12,
            'order' => 0,
        ]);
        Sanctum::actingAs($this->instructor);
    }

    public function test_instructor_can_submit_ready_course_as_hashed_snapshot_and_pending_locks_mutations(): void
    {
        $readiness = $this->getJson("/api/instructor/courses/{$this->course->id}/submission-readiness")->assertOk();
        $readiness->assertJsonPath('readiness.ready', true);

        $response = $this->postJson("/api/instructor/courses/{$this->course->id}/submit")->assertCreated();
        $id = $response->json('submission.id');
        $submission = CourseSubmission::findOrFail($id);
        $this->assertSame(hash('sha256', json_encode($submission->snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), $submission->snapshot_hash);
        $this->assertSame('Secure Laravel APIs', $submission->snapshot['course']['title']);
        $this->postJson("/api/instructor/courses/{$this->course->id}/submit")->assertStatus(409);

        $this->putJson("/api/instructor/courses/{$this->course->id}", ['title' => 'Changed title'])->assertStatus(409);
        $this->postJson("/api/instructor/courses/{$this->course->id}/sections", ['title' => 'Another section'])->assertStatus(409);
    }

    public function test_readiness_rejects_incomplete_course_and_unauthorized_users_cannot_submit(): void
    {
        $this->course->update(['description' => null, 'thumbnail' => null]);
        $response = $this->getJson("/api/instructor/courses/{$this->course->id}/submission-readiness")->assertOk();
        $response->assertJsonPath('readiness.ready', false);
        $response->assertJsonPath('readiness.checks.1.passed', false);
        $this->postJson("/api/instructor/courses/{$this->course->id}/submit")->assertUnprocessable();

        Sanctum::actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']));
        $this->getJson("/api/instructor/courses/{$this->course->id}/submission-readiness")->assertForbidden();
    }

    public function test_readiness_explains_missing_sections_empty_curriculum_and_missing_persisted_thumbnail(): void
    {
        $this->course->sections()->delete();
        $response = $this->getJson("/api/instructor/courses/{$this->course->id}/submission-readiness")->assertOk();
        $response->assertJsonPath('readiness.ready', false);
        $response->assertJsonPath('readiness.checks.6.message', 'Add at least one curriculum section.');
        $response->assertJsonPath('readiness.checks.7.message', 'Add at least one lesson to your curriculum.');
        $this->postJson("/api/instructor/courses/{$this->course->id}/submit")->assertUnprocessable();

        $emptySection = $this->course->sections()->create(['title' => 'Empty module', 'order' => 0]);
        $response = $this->getJson("/api/instructor/courses/{$this->course->id}/submission-readiness")->assertOk();
        $response->assertJsonPath('readiness.checks.6.passed', true);
        $response->assertJsonPath('readiness.checks.7.message', 'Add at least one lesson to your curriculum.');
        $this->assertDatabaseHas('sections', ['id' => $emptySection->id, 'course_id' => $this->course->id]);

        $this->course->update(['thumbnail' => 'https://example.com/remote-image.png']);
        $response = $this->getJson("/api/instructor/courses/{$this->course->id}/submission-readiness")->assertOk();
        $thumbnailCheck = collect($response->json('readiness.checks'))->firstWhere('key', 'thumbnail');
        $this->assertFalse($thumbnailCheck['passed']);
        $this->assertSame('Upload a JPG, PNG, or WebP course thumbnail before submitting for approval.', $thumbnailCheck['message']);
    }

    public function test_admin_can_reject_then_instructor_can_resubmit_and_admin_can_approve(): void
    {
        $this->postJson("/api/instructor/courses/{$this->course->id}/submit")->assertCreated();
        $first = CourseSubmission::where('course_id', $this->course->id)->firstOrFail();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/course-submissions/{$first->id}/reject", ['reason' => 'Add more project detail.'])->assertOk();
        $this->assertSame('draft', $this->course->fresh()->status);
        $this->assertSame('rejected', $first->fresh()->status);
        $this->assertSame($this->admin->id, $first->fresh()->reviewed_by);

        Sanctum::actingAs($this->instructor);
        $this->putJson("/api/instructor/courses/{$this->course->id}", [
            'title' => $this->course->title,
            'description' => 'A revised and more complete course description.',
        ])->assertOk();
        $secondResponse = $this->postJson("/api/instructor/courses/{$this->course->id}/submit")->assertCreated();
        $second = CourseSubmission::findOrFail($secondResponse->json('submission.id'));
        $this->assertSame(2, $second->revision_number);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/course-submissions/{$second->id}/approve")->assertOk();
        $this->assertSame('approved', $second->fresh()->status);
        $this->assertSame('published', $this->course->fresh()->status);
        $this->postJson("/api/admin/course-submissions/{$second->id}/approve")->assertStatus(409);
    }

    public function test_admin_rejection_requires_reason_and_admin_routes_are_role_protected(): void
    {
        $this->postJson("/api/instructor/courses/{$this->course->id}/submit")->assertCreated();
        $submission = CourseSubmission::where('course_id', $this->course->id)->firstOrFail();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/admin/course-submissions/{$submission->id}/reject", ['reason' => ''])->assertUnprocessable();

        Sanctum::actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']));
        $this->getJson('/api/admin/course-submissions')->assertForbidden();
    }
}
