<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseRevisionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_revision_activation_preserves_the_enrolled_students_version_and_progress(): void
    {
        Storage::fake('public');
        Storage::fake('course_materials');
        $instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'revision-'.Str::lower(Str::random(8))]);
        $course = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Versioned Laravel Course',
            'description' => 'A published course with stable historical content.',
            'thumbnail' => 'course-thumbnails/revision.png',
            'price' => '39.00',
            'level' => 'intermediate',
            'status' => 'draft',
        ]);
        Storage::disk('public')->put('course-thumbnails/revision.png', 'image');
        $section = Section::create(['course_id' => $course->id, 'title' => 'API Basics', 'order' => 0]);
        $oldLesson = Lesson::create([
            'section_id' => $section->id,
            'title' => 'Original lesson',
            'type' => 'video',
            'video_url' => 'https://www.youtube.com/watch?v=AbCdEfGh123',
            'duration' => 10,
            'order' => 0,
        ]);

        Sanctum::actingAs($instructor);
        $this->postJson("/api/instructor/courses/{$course->id}/submit")->assertCreated();
        $firstSubmission = CourseSubmission::query()->where('course_id', $course->id)->firstOrFail();
        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/course-submissions/{$firstSubmission->id}/approve")->assertOk();
        $firstVersion = $course->fresh()->active_version_id;

        $enrollment = Enrollment::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'course_version_id' => $firstVersion,
            'progress_percent' => 50,
            'enrolled_at' => now(),
        ]);
        LessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $oldLesson->id,
            'is_completed' => true,
            'completed_at' => now(),
        ]);

        Sanctum::actingAs($instructor);
        $revision = $this->postJson("/api/instructor/courses/{$course->id}/revisions")->assertCreated()->json('course_version');
        $revisionCourseId = $revision['version_course_id'];
        $newLesson = Course::findOrFail($revisionCourseId)->lessons()->firstOrFail();
        $this->assertNotSame($oldLesson->id, $newLesson->id);
        $this->patchJson("/api/instructor/lessons/{$newLesson->id}", [
            'title' => 'Revised lesson',
            'type' => 'video',
            'video_url' => 'https://youtu.be/ZyXwVuTs987',
            'duration' => 12,
        ])->assertOk();
        $this->postJson("/api/instructor/courses/{$course->id}/submit")->assertCreated();
        $revisionSubmission = CourseSubmission::query()->where('course_id', $course->id)->latest('revision_number')->firstOrFail();

        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/course-submissions/{$revisionSubmission->id}/approve")->assertOk();
        $this->assertNotSame($firstVersion, $course->fresh()->active_version_id);
        $this->assertSame('Original lesson', $oldLesson->fresh()->title);
        $this->assertSame('Revised lesson', $newLesson->fresh()->title);
        $this->assertSame(50, $enrollment->fresh()->progress_percent);
        $this->assertDatabaseHas('lesson_progress', ['user_id' => $student->id, 'lesson_id' => $oldLesson->id, 'is_completed' => true]);

        Sanctum::actingAs($student);
        $player = $this->getJson("/api/courses/{$course->id}/player")->assertOk();
        $player->assertJsonPath('course.sections.0.lessons.0.title', 'Original lesson');
        $player->assertJsonMissing(['title' => 'Revised lesson']);
    }

    public function test_published_course_edits_are_rejected_until_a_revision_workspace_exists(): void
    {
        Storage::fake('public');
        $instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $course = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => Category::create(['name' => 'Programming', 'slug' => 'lock-'.Str::lower(Str::random(8))])->id,
            'title' => 'Protected published course',
            'price' => 10,
            'status' => 'published',
        ]);

        Sanctum::actingAs($instructor);
        $this->putJson("/api/instructor/courses/{$course->id}", ['title' => 'Direct mutation'])->assertStatus(409);
        $this->postJson("/api/instructor/courses/{$course->id}/revisions")->assertCreated();
        $this->putJson("/api/instructor/courses/{$course->id}", ['title' => 'Revision mutation'])->assertOk();
        $this->assertSame('Protected published course', $course->fresh()->title);
    }

    public function test_missing_private_resource_does_not_block_revision_and_must_be_repaired_before_submission(): void
    {
        Storage::fake('course_materials');
        $instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $course = Course::create([
            'instructor_id' => $instructor->id,
            'title' => 'Published course with legacy missing file',
            'status' => 'published',
        ]);
        $missingKey = (string) \Illuminate\Support\Str::uuid();
        DB::table('course_resources')->insert([
            'course_id' => $course->id,
            'title' => 'Practice guide',
            'storage_key' => $missingKey,
            'filename' => 'practice-guide.pdf',
            'bytes' => 2286,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($instructor);
        $workspaceId = $this->postJson("/api/instructor/courses/{$course->id}/revisions")
            ->assertCreated()->json('course_version.version_course_id');

        $this->assertDatabaseHas('course_resources', [
            'course_id' => $workspaceId,
            'title' => 'Practice guide',
            'storage_key' => null,
            'filename' => 'practice-guide.pdf',
        ]);
        $response = $this->getJson("/api/instructor/courses/{$course->id}/submission-readiness");
        $response->assertOk()->assertJsonPath('approval_supported', true);
        $resourceCheck = collect($response->json('readiness.checks'))->firstWhere('key', 'resource_placements');
        $this->assertFalse($resourceCheck['passed']);
        $this->assertStringContainsString('Replace or remove it', $resourceCheck['message']);
    }

    public function test_rejected_revision_keeps_the_active_course_and_can_be_resubmitted(): void
    {
        Storage::fake('public');
        $instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'revision-reject-'.Str::lower(Str::random(8))]);
        $course = Course::create([
            'instructor_id' => $instructor->id,
            'category_id' => $category->id,
            'title' => 'Published original',
            'description' => 'The active version remains available during review.',
            'thumbnail' => 'course-thumbnails/original.png',
            'price' => '25.00',
            'level' => 'beginner',
            'status' => 'draft',
        ]);
        Storage::disk('public')->put('course-thumbnails/original.png', 'image');
        $section = Section::create(['course_id' => $course->id, 'title' => 'First section', 'order' => 1]);
        Lesson::create([
            'section_id' => $section->id,
            'title' => 'Original lesson',
            'type' => 'video',
            'video_url' => 'https://www.youtube.com/watch?v=AbCdEfGh123',
            'order' => 1,
        ]);

        Sanctum::actingAs($instructor);
        $this->postJson("/api/instructor/courses/{$course->id}/submit")->assertCreated();
        $initial = CourseSubmission::query()->where('course_id', $course->id)->firstOrFail();
        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/course-submissions/{$initial->id}/approve")->assertOk();
        $activeVersion = $course->fresh()->active_version_id;

        Sanctum::actingAs($instructor);
        $this->postJson("/api/instructor/courses/{$course->id}/revisions")->assertCreated();
        $this->putJson("/api/instructor/courses/{$course->id}", ['title' => 'Proposed revision'])->assertOk();
        $this->postJson("/api/instructor/courses/{$course->id}/submit")->assertCreated();
        $revisionSubmission = CourseSubmission::query()->where('course_id', $course->id)->latest('revision_number')->firstOrFail();

        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/course-submissions/{$revisionSubmission->id}/reject", ['reason' => 'Please clarify the lesson outcomes.'])
            ->assertOk()->assertJsonPath('submission.status', 'rejected');
        $this->assertSame($activeVersion, $course->fresh()->active_version_id);
        $this->assertSame('Published original', $course->fresh()->title);
        $this->assertDatabaseHas('course_versions', [
            'id' => $revisionSubmission->course_version_id,
            'status' => 'rejected',
            'rejection_reason' => 'Please clarify the lesson outcomes.',
        ]);

        Sanctum::actingAs($instructor);
        $this->getJson("/api/instructor/courses/{$course->id}")->assertOk()
            ->assertJsonPath('title', 'Proposed revision')
            ->assertJsonPath('can_edit', true);
        $this->putJson("/api/instructor/courses/{$course->id}", ['title' => 'Corrected revision'])->assertOk();
        $this->postJson("/api/instructor/courses/{$course->id}/submit")->assertCreated();
        $resubmission = CourseSubmission::query()->where('course_id', $course->id)->latest('revision_number')->firstOrFail();

        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/course-submissions/{$resubmission->id}/approve")->assertOk();
        $this->assertNotSame($activeVersion, $course->fresh()->active_version_id);
        $this->assertSame('Corrected revision', $course->fresh()->title);
    }
}
