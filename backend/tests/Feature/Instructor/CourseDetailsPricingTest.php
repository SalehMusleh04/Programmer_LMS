<?php

namespace Tests\Feature\Instructor;

use App\Models\AiRecommendation;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\CodingProject;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Payment;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptQuestion;
use App\Models\Review;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseDetailsPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $this->student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $this->category = Category::create(['name' => 'Programming', 'slug' => 'programming-'.Str::lower(Str::random(8))]);
        Sanctum::actingAs($this->instructor);
    }

    public function test_empty_draft_course_can_be_deleted_without_orphaning_morph_targets(): void
    {
        $course = $this->course('Empty draft');
        $section = $course->sections()->create(['title' => 'Empty section', 'order' => 1]);
        $lesson = $section->lessons()->create([
            'title' => 'Unused lesson', 'type' => 'reading', 'content' => 'Unused', 'order' => 1,
        ]);

        $this->deleteJson("/api/instructor/courses/{$course->id}")->assertNoContent();
        $this->deleteJson("/api/instructor/courses/{$course->id}")->assertNotFound();

        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertDatabaseMissing('sections', ['id' => $section->id]);
        $this->assertDatabaseMissing('lessons', ['id' => $lesson->id]);
        $this->assertSame(0, Quiz::query()->whereIn('quizzable_type', ['course', 'section', 'lesson'])
            ->whereIn('quizzable_id', [$course->id, $section->id, $lesson->id])->count());
    }

    public function test_direct_course_quiz_without_attempts_blocks_deletion(): void
    {
        $course = $this->course('Course quiz');
        $quiz = $this->quizFor($course);

        $this->deleteJson("/api/instructor/courses/{$course->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'This course curriculum has attached quizzes. Reassign or remove them through the authorized quiz workflow before deleting the course.');

        $this->assertDatabaseHas('courses', ['id' => $course->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id, 'quizzable_type' => 'course', 'quizzable_id' => $course->id]);
    }

    public function test_nested_section_and_lesson_quizzes_preserve_attempts_and_snapshots(): void
    {
        $course = $this->course('Nested quizzes');
        $section = $course->sections()->create(['title' => 'Section', 'order' => 1]);
        $lesson = $section->lessons()->create(['title' => 'Lesson', 'type' => 'reading', 'order' => 1]);
        $sectionQuiz = $this->quizFor($section);
        $lessonQuiz = $this->quizFor($lesson);
        [$sectionAttempt, $sectionSnapshot] = $this->attemptWithSnapshot($sectionQuiz);
        [$attempt, $snapshot] = $this->attemptWithSnapshot($lessonQuiz);

        $this->deleteJson("/api/instructor/courses/{$course->id}")->assertConflict();

        $this->assertDatabaseHas('courses', ['id' => $course->id]);
        $this->assertDatabaseHas('sections', ['id' => $section->id, 'course_id' => $course->id]);
        $this->assertDatabaseHas('lessons', ['id' => $lesson->id, 'section_id' => $section->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $sectionQuiz->id, 'quizzable_type' => 'section', 'quizzable_id' => $section->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $lessonQuiz->id, 'quizzable_type' => 'lesson', 'quizzable_id' => $lesson->id]);
        $this->assertDatabaseHas('quiz_attempts', ['id' => $sectionAttempt->id, 'quiz_id' => $sectionQuiz->id]);
        $this->assertDatabaseHas('quiz_attempt_questions', ['id' => $sectionSnapshot->id, 'attempt_id' => $sectionAttempt->id]);
        $this->assertDatabaseHas('quiz_attempts', ['id' => $attempt->id, 'quiz_id' => $lessonQuiz->id]);
        $this->assertDatabaseHas('quiz_attempt_questions', ['id' => $snapshot->id, 'attempt_id' => $attempt->id]);
    }

    public function test_payment_enrollment_and_progress_history_each_block_course_deletion(): void
    {
        $enrolled = $this->course('Enrolled');
        $enrolled->enrollments()->create(['user_id' => $this->student->id]);
        $this->deleteJson("/api/instructor/courses/{$enrolled->id}")->assertConflict();
        $this->assertDatabaseHas('enrollments', ['course_id' => $enrolled->id, 'user_id' => $this->student->id]);

        $paid = $this->course('Paid history');
        $payment = Payment::create([
            'user_id' => $this->student->id,
            'course_id' => $paid->id,
            'stripe_session_id' => 'cs_test_'.Str::random(20),
            'amount' => 25,
            'currency' => 'usd',
            'status' => 'pending',
        ]);
        $this->deleteJson("/api/instructor/courses/{$paid->id}")->assertConflict();
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'course_id' => $paid->id]);

        $progressCourse = $this->course('Progress');
        $section = $progressCourse->sections()->create(['title' => 'Section', 'order' => 1]);
        $lesson = $section->lessons()->create(['title' => 'Lesson', 'type' => 'reading', 'order' => 1]);
        $progress = LessonProgress::create([
            'user_id' => $this->student->id,
            'lesson_id' => $lesson->id,
            'is_completed' => true,
        ]);
        $this->deleteJson("/api/instructor/courses/{$progressCourse->id}")->assertConflict();
        $this->assertDatabaseHas('lesson_progress', ['id' => $progress->id, 'lesson_id' => $lesson->id]);
    }

    public function test_reviews_certificates_recommendations_resources_and_projects_block_course_deletion(): void
    {
        $reviewCourse = $this->course('Reviewed');
        $review = Review::create([
            'user_id' => $this->student->id,
            'reviewable_type' => $reviewCourse->getMorphClass(),
            'reviewable_id' => $reviewCourse->id,
            'rating' => 5,
            'comment' => 'Keep this review.',
        ]);
        $this->deleteJson("/api/instructor/courses/{$reviewCourse->id}")->assertConflict();
        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'reviewable_id' => $reviewCourse->id]);

        $certified = $this->course('Certified');
        $certificate = Certificate::create([
            'user_id' => $this->student->id,
            'course_id' => $certified->id,
            'certificate_code' => 'CERT-'.Str::upper(Str::random(12)),
            'final_score' => 95,
            'issued_at' => now(),
        ]);
        $this->deleteJson("/api/instructor/courses/{$certified->id}")->assertConflict();
        $this->assertDatabaseHas('certificates', ['id' => $certificate->id, 'course_id' => $certified->id]);

        $recommended = $this->course('Recommended');
        $recommendation = AiRecommendation::create([
            'user_id' => $this->student->id,
            'course_id' => $recommended->id,
            'reason' => 'Keep recommendation history.',
        ]);
        $this->deleteJson("/api/instructor/courses/{$recommended->id}")->assertConflict();
        $this->assertDatabaseHas('ai_recommendations', ['id' => $recommendation->id, 'course_id' => $recommended->id]);

        $resourceCourse = $this->course('Has resource');
        $resource = CourseResource::forceCreate([
            'course_id' => $resourceCourse->id,
            'title' => 'Retained file',
            'storage_key' => (string) Str::uuid(),
            'filename' => 'retained.pdf',
            'bytes' => 20,
        ]);
        $this->deleteJson("/api/instructor/courses/{$resourceCourse->id}")->assertConflict();
        $this->assertDatabaseHas('course_resources', ['id' => $resource->id, 'course_id' => $resourceCourse->id]);

        $projectCourse = $this->course('Has project');
        $project = CodingProject::create(['course_id' => $projectCourse->id, 'title' => 'Retained project']);
        $this->deleteJson("/api/instructor/courses/{$projectCourse->id}")->assertConflict();
        $this->assertDatabaseHas('coding_projects', ['id' => $project->id, 'course_id' => $projectCourse->id]);
    }

    public function test_published_and_archived_courses_cannot_be_deleted_and_archived_student_access_remains(): void
    {
        foreach (['published', 'archived'] as $status) {
            $course = $this->course("{$status} course", $status);
            $course->enrollments()->create(['user_id' => $this->student->id]);

            Sanctum::actingAs($this->instructor);
            $this->deleteJson("/api/instructor/courses/{$course->id}")->assertConflict();
            $this->assertDatabaseHas('courses', ['id' => $course->id, 'status' => $status]);
            $this->assertDatabaseHas('enrollments', ['course_id' => $course->id, 'user_id' => $this->student->id]);

            if ($status === 'archived') {
                Sanctum::actingAs($this->student);
                $this->getJson("/api/courses/{$course->id}/player")->assertOk();
            }
        }
    }

    public function test_another_instructor_and_students_cannot_delete_a_course(): void
    {
        $course = $this->course('Owned draft');
        Sanctum::actingAs(User::factory()->create(['role' => 'instructor', 'status' => 'active']));
        $this->deleteJson("/api/instructor/courses/{$course->id}")->assertNotFound();
        $this->assertDatabaseHas('courses', ['id' => $course->id]);

        Sanctum::actingAs($this->student);
        $this->deleteJson("/api/instructor/courses/{$course->id}")->assertForbidden();
        $this->assertDatabaseHas('courses', ['id' => $course->id]);

        Sanctum::actingAs($this->instructor);
        $this->deleteJson('/api/instructor/courses/999999')->assertNotFound();
    }

    private function course(string $title, string $status = 'draft'): Course
    {
        return Course::create([
            'instructor_id' => $this->instructor->id,
            'category_id' => $this->category->id,
            'title' => $title,
            'price' => 25,
            'level' => 'beginner',
            'status' => $status,
        ]);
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
