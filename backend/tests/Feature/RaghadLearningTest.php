<?php
namespace Tests\Feature;

use App\Models\{Course, Enrollment, Quiz, QuizAttempt, User};
use Database\Seeders\RaghadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RaghadLearningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RaghadSeeder::class);
    }

    public function test_details_access_and_analytics(): void
    {
        $course = Course::where('title', 'Web Development Fundamentals')->firstOrFail();
        $this->getJson("/api/courses/{$course->id}")->assertOk()->assertJsonPath('title', $course->title);
        $this->getJson("/api/courses/{$course->id}/player")->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']));
        $this->getJson("/api/courses/{$course->id}/player")->assertNotFound();
        $this->getJson('/api/my-courses/analytics')->assertOk()->assertJsonPath('enrolled_courses', 0)->assertJsonPath('average_progress', 0);
    }

    public function test_media_privacy_and_project_submission(): void
    {
        $course = Course::where('title', 'Web Development Fundamentals')->firstOrFail();
        $course->lessons()->firstOrFail()->update(['video_url' => 'https://example.com/private-video']);
        $project = \App\Models\CodingProject::create(['course_id' => $course->id, 'title' => 'Practice']);
        $this->getJson("/api/courses/{$course->id}")->assertOk()->assertJsonMissing(['video_url' => 'https://example.com/private-video']);
        $url = "/api/courses/{$course->id}/projects/{$project->id}/submission";
        $this->postJson($url, ['submission_url' => 'https://example.com/solution'])->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']));
        $this->postJson($url, ['submission_url' => 'https://example.com/solution'])->assertNotFound();
        Sanctum::actingAs(User::where('email', 'raghad.student@example.com')->firstOrFail());
        $this->getJson("/api/courses/{$course->id}/player")->assertOk()->assertJsonFragment(['video_url' => 'https://example.com/private-video']);
        $this->postJson($url, ['submission_url' => 'http://example.com/solution'])->assertUnprocessable();
        $this->postJson($url, ['submission_url' => 'https://example.com/solution'])->assertOk();
        $this->getJson("/api/courses/{$course->id}/player")->assertJsonFragment(['submission_url' => 'https://example.com/solution']);
    }

    public function test_progress_and_completion(): void
    {
        $student = User::where('email', 'raghad.student@example.com')->firstOrFail();
        $course = Course::where('title', 'Web Development Fundamentals')->firstOrFail();
        Sanctum::actingAs($student);
        $lessons = $course->lessons()->orderBy('lessons.id')->get();
        $url = "/api/courses/{$course->id}/lessons/{$lessons[1]->id}/complete";
        $this->postJson($url)->assertOk()->assertJsonPath('progress_percent', 67);
        $this->postJson($url)->assertOk()->assertJsonPath('progress_percent', 67);
        $this->getJson('/api/my-courses/analytics')->assertOk()->assertJsonPath('completed_lessons', 2)->assertJsonPath('average_progress', 67);
        $this->postJson("/api/courses/{$course->id}/lessons/{$lessons[2]->id}/complete")->assertJsonPath('progress_percent', 100);
        $this->getJson('/api/my-courses/analytics')->assertJsonPath('completed_courses', 1);
        $this->assertNotNull(Enrollment::where('user_id', $student->id)->where('course_id', $course->id)->firstOrFail()->completed_at);
    }

    public function test_grading_retakes_history_and_final_unlocking(): void
    {
        $student = User::where('email', 'raghad.student@example.com')->firstOrFail();
        $course = Course::where('title', 'Web Development Fundamentals')->firstOrFail();
        $final = $course->quizzes()->firstOrFail();
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/{$course->id}/quizzes/{$final->id}")->assertForbidden();
        foreach (Quiz::where('quizzable_type', 'section')->orderBy('id')->get() as $quiz) {
            $question = $quiz->questions()->firstOrFail();
            $correct = $question->options()->where('is_correct', true)->firstOrFail();
            $wrong = $question->options()->where('is_correct', false)->firstOrFail();
            $url = "/api/courses/{$course->id}/quizzes/{$quiz->id}";
            $this->getJson($url)->assertOk()->assertJsonMissingPath('questions.0.options.0.is_correct');
            $this->postJson($url, ['answers' => [$question->id => $wrong->id]])->assertJsonPath('score', 0)->assertJsonPath('passed', false);
            $this->postJson($url, ['answers' => [$question->id => $correct->id]])->assertJsonPath('score', 100)->assertJsonPath('passed', true);
            $this->getJson($url)->assertJsonCount(2, 'attempts')->assertJsonPath('attempts.0.passed', true);
        }
        $this->getJson("/api/courses/{$course->id}/quizzes/{$final->id}")->assertOk();
        $this->assertSame(6, QuizAttempt::where('user_id', $student->id)->count());
    }
}
