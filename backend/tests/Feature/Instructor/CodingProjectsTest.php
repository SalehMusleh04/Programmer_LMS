<?php

namespace Tests\Feature\Instructor;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Section;
use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

class CodingProjectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_list_update_and_delete_a_project(): void
    {
        $owner = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $course = Course::create(['instructor_id' => $owner->id, 'title' => 'Draft', 'status' => 'draft']);
        $section = Section::create(['course_id' => $course->id, 'title' => 'Basics', 'order' => 1]);
        $lesson = Lesson::create([
            'section_id' => $section->id,
            'title' => 'Variables',
            'type' => 'video',
            'video_url' => 'https://www.youtube.com/watch?v=AbCdEfGh123',
            'order' => 1,
        ]);

        Sanctum::actingAs($owner);
        $base = "/api/instructor/courses/{$course->id}/projects";
        $created = $this->postJson($base, [
            'title' => 'Build a counter',
            'description' => 'Practice variables and expressions.',
            'instructions' => 'Implement the counter.',
            'requirements' => 'Use a loop.',
            'deliverables' => 'Submit the source code.',
            'difficulty' => 'beginner',
            'estimated_minutes' => 45,
            'section_id' => $section->id,
            'lesson_id' => $lesson->id,
            'starter_repository_url' => 'https://github.com/example/counter',
            'reference_urls' => ['https://developer.mozilla.org/'],
        ])->assertCreated()->assertJsonPath('course_id', $course->id)
            ->assertJsonPath('section_id', $section->id)
            ->assertJsonPath('lesson_id', $lesson->id);

        $projectId = $created->json('id');
        $this->assertDatabaseHas('coding_projects', [
            'id' => $projectId,
            'course_id' => $course->id,
            'title' => 'Build a counter',
            'difficulty' => 'beginner',
            'estimated_minutes' => 45,
        ]);
        $this->getJson($base)->assertOk()->assertJsonPath('projects.0.id', $projectId);
        $this->getJson("{$base}/{$projectId}")->assertOk()->assertJsonPath('lesson.id', $lesson->id);

        $this->patchJson("{$base}/{$projectId}", [
            'title' => 'Build a better counter',
            'difficulty' => 'intermediate',
            'estimated_minutes' => 60,
        ])->assertOk()->assertJsonPath('title', 'Build a better counter');
        $this->assertDatabaseHas('coding_projects', [
            'id' => $projectId,
            'title' => 'Build a better counter',
            'difficulty' => 'intermediate',
            'estimated_minutes' => 60,
        ]);

        $this->deleteJson("{$base}/{$projectId}")->assertNoContent();
        $this->assertDatabaseMissing('coding_projects', ['id' => $projectId]);
    }

    public function test_project_routes_enforce_authentication_ownership_and_course_placement(): void
    {
        $owner = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $course = Course::create(['instructor_id' => $owner->id, 'title' => 'Owner draft', 'status' => 'draft']);
        $otherCourse = Course::create(['instructor_id' => $owner->id, 'title' => 'Second draft', 'status' => 'draft']);
        $foreignSection = Section::create(['course_id' => $otherCourse->id, 'title' => 'Other section', 'order' => 1]);
        $project = $course->codingProjects()->create(['title' => 'Owned project']);
        $base = "/api/instructor/courses/{$course->id}/projects";

        $this->getJson($base)->assertUnauthorized();
        Sanctum::actingAs($other);
        $this->getJson($base)->assertNotFound();

        Sanctum::actingAs($owner);
        $this->postJson($base, ['title' => 'Misplaced project', 'section_id' => $foreignSection->id])
            ->assertUnprocessable();
        $this->getJson("/api/instructor/courses/{$otherCourse->id}/projects/{$project->id}")
            ->assertNotFound();
    }

    public function test_published_course_projects_require_an_editable_revision(): void
    {
        $owner = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $course = Course::create(['instructor_id' => $owner->id, 'title' => 'Published', 'status' => 'published']);
        Sanctum::actingAs($owner);

        $this->postJson("/api/instructor/courses/{$course->id}/projects", ['title' => 'Unsafe direct edit'])
            ->assertStatus(409);
    }
}
