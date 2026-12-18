<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseContentAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private Course $course;

    private Lesson $videoLesson;

    private Lesson $readingLesson;

    private string $privateVideoId = 'AbCdEfGh123';

    private string $privateReadingBody = 'PRIVATE_READING_BODY_4a192d';

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = User::factory()->create([
            'role' => 'instructor',
            'status' => 'active',
        ]);
        $this->student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        $category = Category::create([
            'name' => 'Programming',
            'slug' => 'programming-'.Str::lower(Str::random(8)),
        ]);

        $this->course = Course::create([
            'instructor_id' => $this->instructor->id,
            'category_id' => $category->id,
            'title' => 'Secure API Design',
            'description' => 'A public course description.',
            'price' => 39.00,
            'level' => 'intermediate',
            'status' => 'published',
        ]);

        $section = Section::create([
            'course_id' => $this->course->id,
            'title' => 'Private learning section',
            'order' => 1,
        ]);

        $this->videoLesson = Lesson::create([
            'section_id' => $section->id,
            'title' => 'Protected video lesson',
            'type' => 'video',
            'video_url' => "https://www.youtube.com/watch?v={$this->privateVideoId}",
            'duration' => 12,
            'order' => 1,
        ]);

        $this->readingLesson = Lesson::create([
            'section_id' => $section->id,
            'title' => 'Protected reading lesson',
            'type' => 'reading',
            'content' => $this->privateReadingBody,
            'duration' => 8,
            'order' => 2,
        ]);
    }

    public function test_public_course_details_exposes_only_catalog_and_curriculum_outline(): void
    {
        $privateStorageKey = (string) Str::uuid();
        $privateDownloadUrl = 'https://private.example.invalid/download/private-course-file';

        CourseResource::forceCreate([
            'course_id' => $this->course->id,
            'section_id' => $this->videoLesson->section_id,
            'lesson_id' => $this->videoLesson->id,
            'title' => 'PRIVATE_RESOURCE_TITLE_5b72',
            'url' => $privateDownloadUrl,
            'storage_key' => $privateStorageKey,
            'filename' => 'private-course-file.zip',
            'bytes' => 50,
        ]);

        $guestResponse = $this->getJson("/api/courses/{$this->course->id}")
            ->assertOk()
            ->assertJsonPath('id', $this->course->id)
            ->assertJsonPath('title', 'Secure API Design')
            ->assertJsonPath('price', 39)
            ->assertJsonPath('category.name', 'Programming')
            ->assertJsonPath('instructor.name', $this->instructor->name)
            ->assertJsonPath('sections.0.title', 'Private learning section')
            ->assertJsonPath('sections.0.lessons.0.title', 'Protected video lesson')
            ->assertJsonPath('sections.0.lessons.0.type', 'video')
            ->assertJsonPath('sections.0.lessons.0.duration', 12)
            ->assertJsonMissingPath('sections.0.lessons.0.video_url')
            ->assertJsonMissingPath('sections.0.lessons.1.content');

        foreach ([
            $this->privateVideoId,
            "https://www.youtube.com/watch?v={$this->privateVideoId}",
            "https://www.youtube-nocookie.com/embed/{$this->privateVideoId}",
            $this->privateReadingBody,
            $privateStorageKey,
            $privateDownloadUrl,
            'PRIVATE_RESOURCE_TITLE_5b72',
        ] as $secret) {
            $guestResponse->assertDontSee($secret, false);
        }

        Sanctum::actingAs(User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]));

        $this->getJson("/api/courses/{$this->course->id}")
            ->assertOk()
            ->assertJsonMissingPath('sections.0.lessons.0.video_url')
            ->assertJsonMissingPath('sections.0.lessons.1.content')
            ->assertDontSee($this->privateVideoId, false)
            ->assertDontSee($this->privateReadingBody, false)
            ->assertDontSee($privateStorageKey, false)
            ->assertDontSee($privateDownloadUrl, false);

        $this->getJson('/api/courses')
            ->assertOk()
            ->assertDontSee($this->privateVideoId, false)
            ->assertDontSee($this->privateReadingBody, false);

        $this->getJson("/api/instructors/{$this->instructor->id}")
            ->assertOk()
            ->assertDontSee($this->privateVideoId, false)
            ->assertDontSee($this->privateReadingBody, false);
    }

    public function test_unpublished_course_is_not_public_and_student_needs_own_enrollment_for_player(): void
    {
        $this->getJson("/api/courses/{$this->course->id}/player")
            ->assertUnauthorized();

        $this->course->update(['status' => 'draft']);
        $this->getJson("/api/courses/{$this->course->id}")->assertNotFound();
        $this->getJson('/api/courses')->assertJsonMissing(['id' => $this->course->id]);

        $this->course->update(['status' => 'published']);
        $unrelatedCourse = Course::create([
            'instructor_id' => $this->instructor->id,
            'category_id' => $this->course->category_id,
            'title' => 'A different course',
            'price' => 19.00,
            'level' => 'beginner',
            'status' => 'published',
        ]);
        $unrelatedCourse->enrollments()->create(['user_id' => $this->student->id]);
        Sanctum::actingAs($this->student);

        $playerResponse = $this->getJson("/api/courses/{$this->course->id}/player")
            ->assertNotFound();

        $playerResponse->assertDontSee($this->privateVideoId, false);
        $this->getJson('/api/courses/'.$this->course->id.'/resources')->assertNotFound();
    }

    public function test_only_active_students_can_call_learning_endpoints(): void
    {
        Sanctum::actingAs($this->instructor);
        $this->getJson("/api/courses/{$this->course->id}/player")->assertForbidden();

        $inactiveStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'pending',
        ]);
        Sanctum::actingAs($inactiveStudent);
        $this->getJson("/api/courses/{$this->course->id}/player")->assertForbidden();
    }

    public function test_enrolled_student_gets_video_and_reading_content_for_published_and_archived_courses(): void
    {
        $this->course->enrollments()->create(['user_id' => $this->student->id]);
        Sanctum::actingAs($this->student);

        foreach (['published', 'archived'] as $status) {
            $this->course->update(['status' => $status]);

            $response = $this->getJson("/api/courses/{$this->course->id}/player")
                ->assertOk()
                ->assertJsonPath('course.sections.0.lessons.0.video_url', "https://www.youtube.com/watch?v={$this->privateVideoId}")
                ->assertJsonPath('course.sections.0.lessons.1.content', $this->privateReadingBody);

            $this->assertStringContainsString($this->privateVideoId, $response->getContent());
            $this->assertStringContainsString($this->privateReadingBody, $response->getContent());
        }

        $this->course->update(['status' => 'draft']);
        $draftResponse = $this->getJson("/api/courses/{$this->course->id}/player")
            ->assertNotFound();
        $draftResponse->assertDontSee($this->privateVideoId, false);
    }

    public function test_instructor_can_edit_own_video_but_not_another_owners_or_published_lesson(): void
    {
        $this->course->update(['status' => 'draft']);
        Sanctum::actingAs($this->instructor);

        $this->patchJson("/api/instructor/lessons/{$this->videoLesson->id}", [
            'title' => 'Instructor updated video',
            'type' => 'video',
            'video_url' => 'https://youtu.be/ZyXwVuTsRq1',
        ])->assertOk()
            ->assertJsonPath('video_url', 'https://www.youtube.com/watch?v=ZyXwVuTsRq1');

        $otherInstructor = User::factory()->create([
            'role' => 'instructor',
            'status' => 'active',
        ]);
        Sanctum::actingAs($otherInstructor);

        $this->patchJson("/api/instructor/lessons/{$this->videoLesson->id}", [
            'title' => 'Unauthorized update',
            'type' => 'video',
            'video_url' => 'https://youtu.be/ZyXwVuTsRq1',
        ])->assertNotFound();

        $this->course->update(['status' => 'published']);
        Sanctum::actingAs($this->instructor);

        $this->patchJson("/api/instructor/lessons/{$this->videoLesson->id}", [
            'title' => 'Published edit',
            'type' => 'video',
            'video_url' => 'https://youtu.be/ZyXwVuTsRq1',
        ])->assertConflict();
    }
}
