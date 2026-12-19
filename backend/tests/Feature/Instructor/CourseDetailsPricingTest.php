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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        Storage::fake('public');
        Sanctum::actingAs($this->instructor);
    }

    public function test_title_only_draft_can_be_created_then_completed_without_a_thumbnail(): void
    {
        $created = $this->postJson('/api/instructor/courses', ['title' => 'Title-only draft'])->assertCreated();
        $courseId = $created->json('id');
        $this->assertDatabaseHas('courses', ['id' => $courseId, 'title' => 'Title-only draft', 'status' => 'draft', 'price' => '0.00']);

        $this->putJson("/api/instructor/courses/{$courseId}", [
            'title' => 'Completed draft title',
            'description' => 'Description saved after the initial draft.',
            'category_id' => $this->category->id,
            'level' => 'intermediate',
            'price' => 24.99,
        ])->assertOk();

        $this->assertDatabaseHas('courses', [
            'id' => $courseId,
            'title' => 'Completed draft title',
            'description' => 'Description saved after the initial draft.',
            'category_id' => $this->category->id,
            'level' => 'intermediate',
            'price' => '24.99',
            'thumbnail' => null,
        ]);
    }

    public function test_thumbnail_upload_is_persisted_retrievable_and_safely_replaced(): void
    {
        $course = $this->course('Thumbnail workflow');
        $first = $this->postJson("/api/instructor/courses/{$course->id}/thumbnail", [
            'thumbnail' => UploadedFile::fake()->create('first.png', 150, 'image/png'),
        ])->assertOk();
        $oldPath = $first->json('thumbnail');
        Storage::disk('public')->assertExists($oldPath);
        $this->assertStringStartsWith('courses/thumbnails/', $oldPath);
        $this->assertStringEndsWith('/storage/'.$oldPath, $first->json('url'));
        $this->assertDatabaseHas('courses', ['id' => $course->id, 'thumbnail' => $oldPath]);
        $this->getJson("/api/instructor/courses/{$course->id}")->assertOk()->assertJsonPath('thumbnail_url', $first->json('url'));

        $this->postJson("/api/instructor/courses/{$course->id}/thumbnail", [
            'thumbnail' => UploadedFile::fake()->create('not-an-image.txt', 5, 'text/plain'),
        ])->assertUnprocessable();
        $this->assertDatabaseHas('courses', ['id' => $course->id, 'thumbnail' => $oldPath]);
        Storage::disk('public')->assertExists($oldPath);

        $second = $this->postJson("/api/instructor/courses/{$course->id}/thumbnail", [
            'thumbnail' => UploadedFile::fake()->create('second.webp', 180, 'image/webp'),
        ])->assertOk();
        $newPath = $second->json('thumbnail');
        $this->assertNotSame($oldPath, $newPath);
        $this->assertDatabaseHas('courses', ['id' => $course->id, 'thumbnail' => $newPath]);
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_thumbnail_upload_rejects_oversized_images_and_never_accepts_a_client_path(): void
    {
        $course = $this->course('Thumbnail validation');
        $this->postJson("/api/instructor/courses/{$course->id}/thumbnail", [
            'thumbnail' => UploadedFile::fake()->create('too-large.png', 3073, 'image/png'),
        ])->assertUnprocessable();
        $this->putJson("/api/instructor/courses/{$course->id}", [
            'title' => $course->title,
            'thumbnail' => 'C:\\Users\\Orange\\Desktop\\image.png',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('courses', ['id' => $course->id, 'thumbnail' => null]);
    }

    public function test_course_creation_persists_the_submitted_details_and_returns_to_the_catalog(): void
    {
        $response = $this->postJson('/api/instructor/courses', [
            'title' => 'Persisted course details',
            'description' => 'This description must be saved with the initial course request.',
            'category_id' => $this->category->id,
            'level' => 'advanced',
            'price' => 79.50,
        ])->assertCreated();

        $courseId = $response->json('id');
        $this->assertDatabaseHas('courses', [
            'id' => $courseId,
            'instructor_id' => $this->instructor->id,
            'title' => 'Persisted course details',
            'description' => 'This description must be saved with the initial course request.',
            'category_id' => $this->category->id,
            'level' => 'advanced',
            'price' => '79.50',
            'status' => 'draft',
        ]);

        $this->getJson('/api/instructor/courses')->assertOk()->assertJsonPath('courses.data.0.id', $courseId);
        $this->getJson("/api/instructor/courses/{$courseId}")->assertOk()->assertJsonPath('can_edit', true);
    }

    public function test_course_creation_saves_sections_and_youtube_lessons_as_one_curriculum(): void
    {
        $response = $this->postJson('/api/instructor/courses', [
            'title' => 'Course with curriculum',
            'category_id' => $this->category->id,
            'sections' => [
                ['title' => 'Getting started', 'lessons' => [
                    ['title' => 'Welcome', 'type' => 'video', 'video_url' => 'https://youtu.be/AbCdEfGh123', 'duration' => 6],
                    ['title' => 'First program', 'type' => 'video', 'video_url' => 'https://www.youtube.com/watch?v=ZyXwVuTs987', 'duration' => 12],
                ]],
                ['title' => 'Next steps', 'lessons' => [
                    ['title' => 'Practice', 'type' => 'video', 'video_url' => 'https://youtube.com/shorts/QwErTyUi789'],
                ]],
            ],
        ])->assertCreated();

        $courseId = $response->json('id');
        $sectionIds = \App\Models\Section::query()->where('course_id', $courseId)->orderBy('order')->pluck('id');
        $this->assertCount(2, $sectionIds);
        $this->assertDatabaseHas('sections', ['course_id' => $courseId, 'title' => 'Getting started', 'order' => 1]);
        $this->assertDatabaseHas('sections', ['course_id' => $courseId, 'title' => 'Next steps', 'order' => 2]);
        $this->assertDatabaseHas('lessons', ['section_id' => $sectionIds[0], 'title' => 'Welcome', 'video_url' => 'https://www.youtube.com/watch?v=AbCdEfGh123', 'order' => 1]);
        $this->assertDatabaseHas('lessons', ['section_id' => $sectionIds[0], 'title' => 'First program', 'video_url' => 'https://www.youtube.com/watch?v=ZyXwVuTs987', 'order' => 2]);
        $this->assertDatabaseHas('lessons', ['section_id' => $sectionIds[1], 'title' => 'Practice', 'video_url' => 'https://www.youtube.com/watch?v=QwErTyUi789', 'order' => 1]);
        $this->assertSame(3, \App\Models\Course::query()->findOrFail($courseId)->lessons()->count());
    }

    public function test_invalid_video_url_prevents_partial_course_and_curriculum_creation(): void
    {
        $this->postJson('/api/instructor/courses', [
            'title' => 'Invalid curriculum draft',
            'category_id' => $this->category->id,
            'sections' => [['title' => 'Section', 'lessons' => [[
                'title' => 'Not YouTube', 'type' => 'video', 'video_url' => 'https://example.com/watch?v=AbCdEfGh123',
            ]]]],
        ])->assertUnprocessable()->assertJsonValidationErrors('sections.0.lessons.0.video_url');

        $this->assertDatabaseMissing('courses', ['title' => 'Invalid curriculum draft']);
        $this->assertDatabaseCount('sections', 0);
        $this->assertDatabaseCount('lessons', 0);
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
