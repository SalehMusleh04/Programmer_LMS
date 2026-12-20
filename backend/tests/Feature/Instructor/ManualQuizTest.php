<?php

namespace Tests\Feature\Instructor;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManualQuizTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;
    private Course $course;
    private $section;
    private $lesson;
    private CourseVersion $activeVersion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'manual-quiz-category']);
        $this->course = $this->instructor->courses()->create([
            'category_id' => $category->id, 'title' => 'Published course', 'status' => 'published',
        ]);
        $this->activeVersion = CourseVersion::create([
            'course_id' => $this->course->id, 'version_course_id' => $this->course->id,
            'version_number' => 1, 'status' => 'approved', 'author_id' => $this->instructor->id,
            'activated_at' => now(),
        ]);
        $this->course->update(['active_version_id' => $this->activeVersion->id]);
        $this->section = $this->course->sections()->create(['title' => 'Basics']);
        $this->lesson = $this->section->lessons()->create(['type' => 'reading', 'title' => 'Variables', 'content' => 'Variables']);
    }

    private function payload(): array
    {
        return [
            'title' => 'Variables check', 'course_id' => $this->course->id,
            'quizzable_type' => 'lesson', 'quizzable_id' => $this->lesson->id,
            'difficulty' => 'easy', 'pass_score' => 50, 'duration_minutes' => 1,
            'max_attempts' => 1, 'total_marks' => 10,
            'questions' => [[
                'question_text' => 'Which is a variable?', 'type' => 'mcq', 'explanation' => 'Names refer to values.',
                'correct_option' => 1,
                'options' => [['option_text' => 'A literal'], ['option_text' => '$name'], ['option_text' => 'A comment']],
            ]],
        ];
    }

    public function test_instructor_saves_manual_quiz_published_on_the_active_lesson_and_student_completes_it(): void
    {
        Sanctum::actingAs($this->instructor);
        $response = $this->postJson('/api/instructor/manual-quizzes', $this->payload())->assertCreated()
            ->assertJsonPath('is_published', true)->assertJsonPath('is_ai_generated', false)
            ->assertJsonPath('quizzable_type', 'lesson')->assertJsonPath('quizzable_id', $this->lesson->id)
            ->assertJsonPath('questions.0.options.1.is_correct', true);
        $quizId = $response->json('id');
        $this->assertSame(1, CourseVersion::count(), 'Quiz creation must not create or submit a course revision.');

        $olderTree = $this->course->replicate();
        $olderTree->canonical_course_id = $this->course->id;
        $olderTree->active_version_id = null;
        $olderTree->status = 'draft';
        $olderTree->save();
        $olderVersion = CourseVersion::create([
            'course_id' => $this->course->id, 'version_course_id' => $olderTree->id,
            'version_number' => 2, 'status' => 'approved', 'author_id' => $this->instructor->id,
        ]);

        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $student->enrollments()->create(['course_id' => $this->course->id, 'course_version_id' => $this->activeVersion->id]);
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/{$this->course->id}/player")->assertOk()
            ->assertJsonPath('quizzes.0.id', $quizId)
            ->assertJsonPath('quizzes.0.quizzable_type', 'lesson')
            ->assertJsonPath('quizzes.0.quizzable_id', $this->lesson->id);
        $started = $this->postJson("/api/courses/{$this->course->id}/quizzes/$quizId/attempts")
            ->assertOk()->assertJsonPath('id', $quizId)->assertJsonCount(3, 'questions.0.options')
            ->assertJsonMissingPath('questions.0.options.1.is_correct');
        $attempt = $started->json('attempt_id');
        $this->postJson("/api/courses/{$this->course->id}/quizzes/$quizId/attempts/$attempt/submit", [
            'answers' => [$started->json('questions.0.id') => $started->json('questions.0.options.1.id')],
        ])->assertOk()->assertJsonPath('score', 100)->assertJsonPath('passed', true);
        $this->assertDatabaseHas('quiz_attempts', [
            'id' => $attempt, 'quiz_id' => $quizId, 'status' => 'completed', 'earned_marks' => 10,
        ]);
        $this->postJson("/api/courses/{$this->course->id}/quizzes/$quizId/attempts")
            ->assertForbidden();

        $olderStudent = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $olderStudent->enrollments()->create(['course_id' => $this->course->id, 'course_version_id' => $olderVersion->id]);
        Sanctum::actingAs($olderStudent);
        $this->getJson("/api/courses/{$this->course->id}/player")->assertOk()->assertJsonCount(0, 'quizzes');
        $this->postJson("/api/courses/{$this->course->id}/quizzes/$quizId/attempts")->assertNotFound();
    }

    public function test_manual_quiz_targets_are_owner_scoped_and_unenrolled_students_cannot_access(): void
    {
        Sanctum::actingAs($this->instructor);
        $other = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        Sanctum::actingAs($other);
        $this->postJson('/api/instructor/manual-quizzes', $this->payload())->assertNotFound();

        Sanctum::actingAs($this->instructor);
        $id = $this->postJson('/api/instructor/manual-quizzes', $this->payload())->assertCreated()->json('id');
        $stranger = User::factory()->create(['role' => 'student', 'status' => 'active']);
        Sanctum::actingAs($stranger);
        $this->postJson("/api/courses/{$this->course->id}/quizzes/$id/attempts")->assertNotFound();
    }

    public function test_manual_quiz_accepts_course_section_and_lesson_targets_without_creating_revisions(): void
    {
        Sanctum::actingAs($this->instructor);
        foreach ([
            ['course', $this->course->id],
            ['section', $this->section->id],
            ['lesson', $this->lesson->id],
        ] as [$type, $id]) {
            $created = $this->postJson('/api/instructor/manual-quizzes', [
                ...$this->payload(), 'quizzable_type' => $type, 'quizzable_id' => $id,
            ])->assertCreated()->assertJsonPath('quizzable_type', $type)->assertJsonPath('quizzable_id', $id);
            $this->assertDatabaseHas('quizzes', [
                'id' => $created->json('id'), 'quizzable_type' => $type, 'quizzable_id' => $id,
                'is_published' => true, 'is_ai_generated' => false,
            ]);
        }
        $this->assertSame(1, CourseVersion::count());
    }

    public function test_manual_quiz_keeps_original_id_and_resolves_it_only_in_the_enrolled_version(): void
    {
        DB::table('lessons')->insert([
            'id' => 97, 'section_id' => $this->section->id,
            'title' => 'Original 97', 'type' => 'reading', 'content' => 'Original lesson text',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('lessons')->where('id', 97)->update(['original_lesson_id' => 97]);
        $originalLesson = \App\Models\Lesson::findOrFail(97);
        $this->section->update(['original_section_id' => $this->section->id]);

        $workspace = $this->course->replicate();
        $workspace->canonical_course_id = $this->course->id;
        $workspace->active_version_id = null;
        $workspace->status = 'draft';
        $workspace->save();
        $copiedSection = $workspace->sections()->create([
            'title' => $this->section->title, 'original_section_id' => $this->section->id,
        ]);
        DB::table('lessons')->insert([
            'id' => 977, 'section_id' => $copiedSection->id,
            'title' => 'Version copy 977', 'type' => 'reading', 'content' => 'Version-specific visible text',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('lessons')->where('id', 977)->update(['original_lesson_id' => $originalLesson->id]);
        $this->activeVersion->update(['version_course_id' => $workspace->id]);

        Sanctum::actingAs($this->instructor);
        $this->getJson("/api/instructor/courses/{$this->course->id}/quiz-sources")
            ->assertOk()->assertJsonPath('sections.0.lessons.0.id', 97)
            ->assertJsonMissing(['id' => 977]);
        $quiz = $this->postJson('/api/instructor/manual-quizzes', [
            ...$this->payload(), 'quizzable_id' => 97,
        ])->assertCreated()->assertJsonPath('quizzable_id', 97);
        $quizId = $quiz->json('id');
        $this->assertDatabaseHas('quizzes', ['id' => $quizId, 'quizzable_type' => 'lesson', 'quizzable_id' => 97]);
        $this->assertDatabaseMissing('quizzes', ['id' => $quizId, 'quizzable_id' => 977]);
        $sectionQuizId = $this->postJson('/api/instructor/manual-quizzes', [
            ...$this->payload(), 'quizzable_type' => 'section', 'quizzable_id' => $this->section->id,
        ])->assertCreated()->assertJsonPath('quizzable_id', $this->section->id)->json('id');
        $this->assertDatabaseHas('quizzes', [
            'id' => $sectionQuizId, 'quizzable_type' => 'section', 'quizzable_id' => $this->section->id,
        ]);

        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $student->enrollments()->create(['course_id' => $this->course->id, 'course_version_id' => $this->activeVersion->id]);
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/{$this->course->id}/player")
            ->assertOk()->assertJsonPath('quizzes.0.id', $quizId)
            ->assertJsonPath('quizzes.0.quizzable_id', 97)
            ->assertJsonPath('course.sections.0.lessons.0.id', 977)
            ->assertJsonPath('course.sections.0.lessons.0.original_lesson_id', 97);
        $this->getJson("/api/courses/{$this->course->id}/player")->assertJsonFragment([
            'id' => $sectionQuizId, 'quizzable_type' => 'section', 'quizzable_id' => $this->section->id,
        ]);
        $started = $this->postJson("/api/courses/{$this->course->id}/quizzes/{$quizId}/attempts")
            ->assertOk()->assertJsonCount(3, 'questions.0.options');
        $attemptId = $started->json('attempt_id');
        $this->postJson("/api/courses/{$this->course->id}/quizzes/{$quizId}/attempts/{$attemptId}/submit", [
            'answers' => [$started->json('questions.0.id') => $started->json('questions.0.options.1.id')],
        ])->assertOk()->assertJsonPath('score', 100);
        $this->assertDatabaseHas('quiz_attempts', ['id' => $attemptId, 'quiz_id' => $quizId, 'status' => 'completed']);

        $unmapped = $this->course->replicate();
        $unmapped->canonical_course_id = $this->course->id;
        $unmapped->active_version_id = null;
        $unmapped->status = 'draft';
        $unmapped->save();
        $unmappedSection = $unmapped->sections()->create(['title' => 'Unmapped section']);
        $unmappedSection->lessons()->create(['title' => 'Unmapped lesson', 'type' => 'reading', 'content' => 'No trusted match']);
        $otherVersion = CourseVersion::create([
            'course_id' => $this->course->id, 'version_course_id' => $unmapped->id,
            'version_number' => 2, 'status' => 'approved', 'author_id' => $this->instructor->id,
        ]);
        $unmappedStudent = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $unmappedStudent->enrollments()->create(['course_id' => $this->course->id, 'course_version_id' => $otherVersion->id]);
        Sanctum::actingAs($unmappedStudent);
        $this->getJson("/api/courses/{$this->course->id}/player")->assertOk()->assertJsonCount(0, 'quizzes');
    }

    public function test_manual_quiz_creation_is_not_blocked_by_a_pending_course_submission(): void
    {
        $this->course->update(['status' => 'draft']);
        DB::table('course_submissions')->insert([
            'course_id' => $this->course->id, 'instructor_id' => $this->instructor->id,
            'revision_number' => 1, 'status' => 'pending', 'snapshot' => '{}',
            'snapshot_hash' => str_repeat('b', 64), 'submitted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($this->instructor);
        $this->postJson('/api/instructor/manual-quizzes', $this->payload())
            ->assertCreated()->assertJsonPath('is_published', true);
    }

    public function test_quiz_expiry_and_attempt_deadline_are_enforced_by_server(): void
    {
        Sanctum::actingAs($this->instructor);
        $quizId = $this->postJson('/api/instructor/manual-quizzes', $this->payload())->assertCreated()->json('id');
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $student->enrollments()->create(['course_id' => $this->course->id, 'course_version_id' => $this->activeVersion->id]);
        Sanctum::actingAs($student);
        $attempt = $this->postJson("/api/courses/{$this->course->id}/quizzes/$quizId/attempts")->assertOk()->json('attempt_id');
        $this->travel(61)->seconds();
        $this->postJson("/api/courses/{$this->course->id}/quizzes/$quizId/attempts/$attempt/submit", ['answers' => []])
            ->assertConflict();
        $this->assertDatabaseHas('quiz_attempts', ['id' => $attempt, 'status' => 'expired']);
    }
}
