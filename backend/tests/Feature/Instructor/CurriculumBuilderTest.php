<?php

namespace Tests\Feature\Instructor;

use App\Models\Category;
use App\Models\CodingProject;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptQuestion;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CurriculumBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private Course $course;

    private Section $section;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $this->student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $category = Category::create(['name' => 'Programming', 'slug' => 'programming-'.Str::lower(Str::random(8))]);
        $this->course = Course::create([
            'instructor_id' => $this->instructor->id,
            'category_id' => $category->id,
            'title' => 'Draft Course',
            'price' => 25,
            'level' => 'beginner',
            'status' => 'draft',
        ]);
        $this->section = $this->course->sections()->create(['title' => 'Section One', 'order' => 1]);
        $this->lesson = $this->section->lessons()->create([
            'title' => 'Lesson One',
            'type' => 'video',
            'video_url' => 'https://www.youtube.com/watch?v=AbCdEfGh123',
            'content' => null,
            'duration' => 10,
            'order' => 1,
        ]);

        Sanctum::actingAs($this->instructor);
    }

    public function test_eligible_empty_lesson_can_be_deleted(): void
    {
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertNoContent();
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertNotFound();

        $this->assertDatabaseMissing('lessons', ['id' => $this->lesson->id]);
        $this->assertDatabaseHas('sections', ['id' => $this->section->id, 'course_id' => $this->course->id]);
    }

    public function test_lesson_with_quiz_even_without_attempts_is_preserved(): void
    {
        $quiz = $this->quizFor($this->lesson);

        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'This lesson has an attached quiz. Reassign or remove it through the authorized quiz workflow before deleting the lesson.');

        $this->assertDatabaseHas('lessons', ['id' => $this->lesson->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id, 'quizzable_type' => 'lesson', 'quizzable_id' => $this->lesson->id]);
    }

    public function test_lesson_quiz_attempt_and_snapshot_are_preserved(): void
    {
        $quiz = $this->quizFor($this->lesson);
        [$attempt, $snapshot] = $this->attemptWithSnapshot($quiz);

        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertConflict();

        $this->assertDatabaseHas('lessons', ['id' => $this->lesson->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id]);
        $this->assertDatabaseHas('quiz_attempts', ['id' => $attempt->id, 'quiz_id' => $quiz->id]);
        $this->assertDatabaseHas('quiz_attempt_questions', ['id' => $snapshot->id, 'attempt_id' => $attempt->id]);
    }

    public function test_lesson_progress_resources_and_projects_block_deletion(): void
    {
        LessonProgress::create(['user_id' => $this->student->id, 'lesson_id' => $this->lesson->id, 'is_completed' => true]);
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertConflict();
        $this->assertDatabaseHas('lesson_progress', ['user_id' => $this->student->id, 'lesson_id' => $this->lesson->id]);

        LessonProgress::query()->delete();
        $resource = CourseResource::forceCreate([
            'course_id' => $this->course->id,
            'section_id' => $this->section->id,
            'lesson_id' => $this->lesson->id,
            'title' => 'Reference guide',
            'storage_key' => (string) Str::uuid(),
            'filename' => 'guide.pdf',
            'bytes' => 10,
        ]);
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertConflict();
        $this->assertDatabaseHas('course_resources', ['id' => $resource->id, 'lesson_id' => $this->lesson->id]);

        $resource->delete();
        $project = CodingProject::create([
            'course_id' => $this->course->id,
            'section_id' => $this->section->id,
            'lesson_id' => $this->lesson->id,
            'title' => 'Lesson project',
        ]);
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertConflict();
        $this->assertDatabaseHas('coding_projects', ['id' => $project->id, 'lesson_id' => $this->lesson->id]);
    }

    public function test_section_deletion_requires_empty_section_without_quizzes_or_other_references(): void
    {
        $this->deleteJson("/api/instructor/sections/{$this->section->id}")->assertConflict();
        $this->assertDatabaseHas('sections', ['id' => $this->section->id]);
        $this->assertDatabaseHas('lessons', ['id' => $this->lesson->id]);

        $this->lesson->delete();
        $quiz = $this->quizFor($this->section);
        [$attempt, $snapshot] = $this->attemptWithSnapshot($quiz);
        $this->deleteJson("/api/instructor/sections/{$this->section->id}")->assertConflict();
        $this->assertDatabaseHas('sections', ['id' => $this->section->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id, 'quizzable_type' => 'section']);
        $this->assertDatabaseHas('quiz_attempts', ['id' => $attempt->id, 'quiz_id' => $quiz->id]);
        $this->assertDatabaseHas('quiz_attempt_questions', ['id' => $snapshot->id, 'attempt_id' => $attempt->id]);
    }

    public function test_eligible_empty_section_can_be_deleted(): void
    {
        $empty = $this->course->sections()->create(['title' => 'Empty section', 'order' => 2]);

        $this->deleteJson("/api/instructor/sections/{$empty->id}")->assertNoContent();
        $this->deleteJson("/api/instructor/sections/{$empty->id}")->assertNotFound();

        $this->assertDatabaseMissing('sections', ['id' => $empty->id]);
    }

    public function test_student_other_instructor_and_published_content_cannot_be_deleted(): void
    {
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertNoContent();
        $this->lesson = $this->section->lessons()->create([
            'title' => 'Lesson Two', 'type' => 'reading', 'content' => 'Text', 'order' => 2,
        ]);

        $otherInstructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        Sanctum::actingAs($otherInstructor);
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertNotFound();

        Sanctum::actingAs($this->student);
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertForbidden();

        Sanctum::actingAs($this->instructor);
        $this->course->update(['status' => 'published']);
        $this->deleteJson("/api/instructor/lessons/{$this->lesson->id}")->assertConflict();
        $this->assertDatabaseHas('lessons', ['id' => $this->lesson->id]);

        $this->deleteJson('/api/instructor/lessons/999999')->assertNotFound();
    }

    public function test_section_and_lesson_create_edit_and_reorder_keep_stable_ids_and_video_data(): void
    {
        $secondSection = $this->postJson("/api/instructor/courses/{$this->course->id}/sections", ['title' => 'Section Two'])
            ->assertCreated()
            ->json();
        $secondLesson = $this->postJson("/api/instructor/sections/{$secondSection['id']}/lessons", [
            'title' => 'New video',
            'type' => 'video',
            'video_url' => 'https://youtu.be/ZyXwVuTsRq1',
            'duration' => 15,
        ])->assertCreated()->json();

        $this->patchJson("/api/instructor/sections/{$secondSection['id']}", ['title' => 'Updated Section'])
            ->assertOk()->assertJsonPath('title', 'Updated Section');
        $this->patchJson("/api/instructor/lessons/{$secondLesson['id']}", [
            'title' => 'Updated video',
            'type' => 'video',
            'video_url' => 'https://youtu.be/ZyXwVuTsRq1',
            'duration' => 15,
        ])->assertOk()
            ->assertJsonPath('title', 'Updated video')
            ->assertJsonPath('video_url', 'https://www.youtube.com/watch?v=ZyXwVuTsRq1');

        $this->patchJson("/api/instructor/courses/{$this->course->id}/sections/order", [
            'section_ids' => [$secondSection['id'], $this->section->id],
        ])->assertOk()->assertJsonPath('sections.0.id', $secondSection['id']);

        $this->patchJson("/api/instructor/sections/{$secondSection['id']}/lessons/order", [
            'lesson_ids' => [$secondLesson['id']],
        ])->assertOk()->assertJsonPath('lessons.0.id', $secondLesson['id']);

        $foreignCourse = $this->course->replicate();
        $foreignCourse->title = 'Another draft';
        $foreignCourse->save();
        $foreignSection = $foreignCourse->sections()->create(['title' => 'Foreign', 'order' => 1]);

        $this->patchJson("/api/instructor/courses/{$this->course->id}/sections/order", [
            'section_ids' => [$secondSection['id'], $foreignSection->id],
        ])->assertUnprocessable();

        $this->assertDatabaseHas('sections', ['id' => $secondSection['id'], 'course_id' => $this->course->id]);
        $this->assertDatabaseHas('lessons', [
            'id' => $secondLesson['id'],
            'section_id' => $secondSection['id'],
            'video_url' => 'https://www.youtube.com/watch?v=ZyXwVuTsRq1',
        ]);
        $this->assertDatabaseHas('lessons', ['id' => $this->lesson->id, 'section_id' => $this->section->id]);
    }

    public function test_reading_lessons_require_and_persist_content_and_video_hosts_are_validated(): void
    {
        $this->postJson("/api/instructor/sections/{$this->section->id}/lessons", [
            'title' => 'Empty reading',
            'type' => 'reading',
        ])->assertUnprocessable()->assertJsonValidationErrors('content');

        $reading = $this->postJson("/api/instructor/sections/{$this->section->id}/lessons", [
            'title' => 'Laravel database notes',
            'type' => 'reading',
            'content' => 'Sections contain lessons, and each lesson remains linked to its original section.',
        ])->assertCreated()->json();
        $this->assertDatabaseHas('lessons', [
            'id' => $reading['id'],
            'section_id' => $this->section->id,
            'type' => 'reading',
            'content' => 'Sections contain lessons, and each lesson remains linked to its original section.',
        ]);

        $this->postJson("/api/instructor/sections/{$this->section->id}/lessons", [
            'title' => 'Invalid video host',
            'type' => 'video',
            'video_url' => 'https://not-youtube.example/?v=AbCdEfGh123',
        ])->assertUnprocessable()->assertJsonValidationErrors('video_url');
    }

    private function quizFor(Course|Section|Lesson $source): Quiz
    {
        return Quiz::create([
            'quizzable_type' => $source->getMorphClass(),
            'quizzable_id' => $source->id,
            'title' => 'Protected quiz',
            'is_ai_generated' => true,
            'pass_score' => 60,
        ]);
    }

    /** @return array{QuizAttempt, QuizAttemptQuestion} */
    private function attemptWithSnapshot(Quiz $quiz): array
    {
        $attempt = QuizAttempt::create([
            'user_id' => $this->student->id,
            'quiz_id' => $quiz->id,
            'score' => 80,
            'passed' => true,
            'submitted_at' => now(),
            'attempt_number' => 1,
            'status' => 'completed',
            'earned_marks' => 8,
        ]);
        $snapshot = QuizAttemptQuestion::create([
            'attempt_id' => $attempt->id,
            'type' => 'mcq',
            'question_text' => 'Snapshot question',
            'options' => ['A', 'B'],
            'correct_answer' => ['A'],
            'student_answer' => ['A'],
            'marks' => 10,
            'order' => 1,
        ]);

        return [$attempt, $snapshot];
    }
}
