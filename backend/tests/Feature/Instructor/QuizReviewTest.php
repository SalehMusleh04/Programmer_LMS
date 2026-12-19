<?php

namespace Tests\Feature\Instructor;

use App\Models\Course;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\QuizTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuizReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $student;

    private Course $course;

    private QuizAttempt $attempt;

    private int $code;

    private string $review;

    private string $result;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        Http::preventStrayRequests();
        $this->seed(QuizTestSeeder::class);
        $this->course = Course::where('title', 'Python Basics - Quiz Lab')->firstOrFail();
        $this->teacher = $this->course->instructor;
        $this->student = $this->course->students->first();
        $quiz = $this->course->quizzes()->create([
            'title' => 'Changed quiz', 'is_ai_generated' => true, 'is_published' => true,
            'questions_count' => 5, 'total_marks' => 50, 'pass_score' => 98, 'requires_review' => false,
        ]);
        $this->attempt = $quiz->attempts()->create([
            'user_id' => $this->student->id, 'status' => 'pending_review', 'submitted_at' => now(),
            'config_snapshot' => ['course_id' => $this->course->id, 'settings' => [
                'title' => 'Original quiz', 'programming_language' => 'Python', 'total_marks' => 10,
                'questions_count' => 2, 'pass_score' => 80, 'requires_review' => true,
                'generation_blueprint' => ['private-blueprint'],
            ]],
            'earned_marks' => 7, 'score' => 70, 'passed' => false,
        ])->refresh();
        $this->attempt->questions()->create([
            'order' => 1, 'type' => 'true_false', 'question_text' => 'True or false?', 'marks' => 4, 'auto_marks' => 4,
            'correct_answer' => ['value' => false], 'student_answer' => ['value' => false, 'revision' => 1],
            'grading_results' => ['state' => 'graded', 'outcome' => 'correct', 'passed' => 1, 'total' => 1],
        ]);
        $this->code = $this->attempt->questions()->create([
            'order' => 2, 'type' => 'write_code', 'question_text' => 'Write a function', 'marks' => 6, 'auto_marks' => 3,
            'starter_code' => 'def f(n):', 'correct_answer' => ['value' => 'private-reference'],
            'explanation' => 'private-explanation', 'test_cases' => [['stdin' => 'private-case']],
            'student_answer' => ['value' => "def f(n):\n    return n", 'revision' => 2],
            'grading_results' => ['state' => 'graded', 'outcome' => 'tested', 'passed' => 1, 'total' => 2,
                'cases' => ['passed', 'wrong_output'], 'tokens' => ['private-token']],
        ])->id;
        $this->review = "/api/instructor/quizzes/$quiz->id/attempts/{$this->attempt->id}/review";
        $this->result = "/api/courses/{$this->course->id}/ai-quizzes/$quiz->id/attempts/{$this->attempt->id}/result";
    }

    private function version(): string
    {
        Sanctum::actingAs($this->teacher);

        return $this->getJson($this->review)->assertOk()->json('version');
    }

    private function adjust(string $version, mixed $mark, array $extra = []): array
    {
        return $this->patchJson($this->review, $extra + ['version' => $version, 'questions' => [
            ['question_id' => $this->code, 'override_marks' => $mark],
        ]])->assertOk()->json();
    }

    public function test_only_the_owner_can_review_submissions_and_keys_are_never_returned(): void
    {
        $this->getJson($this->review)->assertUnauthorized();
        Sanctum::actingAs($this->student);
        $this->getJson($this->review)->assertForbidden();
        $this->postJson($this->review.'/approve')->assertForbidden();
        $version = $this->version();
        $this->getJson($this->review)->assertJsonPath('quiz.title', 'Original quiz')
            ->assertJsonPath('questions.0.student_answer', false)
            ->assertJsonPath('questions.1.student_answer', "def f(n):\n    return n")
            ->assertJsonPath('questions.1.starter_code', 'def f(n):')
            ->assertJsonPath('questions.1.grading.cases.1', 'wrong_output')
            ->assertJsonMissingPath('questions.0.correct_answer')->assertDontSee('private-')
            ->assertHeader('Cache-Control', 'no-store, private');
        Sanctum::actingAs(User::factory()->create(['role' => 'instructor', 'status' => 'active']));
        $this->getJson($this->review)->assertNotFound();
        $this->patchJson($this->review, ['version' => $version, 'instructor_feedback' => 'Edit'])->assertNotFound();
        $this->postJson($this->review.'/approve', ['version' => $version])->assertNotFound();
        $this->postJson($this->review.'/publish', ['version' => $version])->assertNotFound();
        Sanctum::actingAs($this->teacher);
        $this->attempt->update(['submitted_at' => null, 'status' => 'in_progress']);
        $this->getJson($this->review)->assertNotFound();
    }

    public function test_review_approval_and_publication_use_snapshot_and_hide_unreleased_feedback(): void
    {
        $version = $this->version();
        $this->postJson($this->review.'/publish', ['version' => $version])->assertConflict();
        $saved = $this->patchJson($this->review, [
            'version' => $version, 'instructor_feedback' => 'Good progress',
            'questions' => [['question_id' => $this->code, 'override_marks' => '3.95', 'instructor_feedback' => 'Check negatives']],
        ])->assertOk()->assertJsonPath('score', 80)->assertJsonPath('earned_marks', '7.95')
            ->assertJsonPath('passed', true)->assertJsonPath('questions.1.auto_marks', '3.00')
            ->assertJsonPath('questions.1.earned_marks', '3.95')->assertJsonPath('can_approve', true)
            ->assertJsonPath('can_publish', false)->assertDontSee('private-')->json('version');
        $this->postJson($this->review.'/approve', ['version' => $version])->assertConflict();
        $approved = $this->postJson($this->review.'/approve', ['version' => $saved])->assertOk()
            ->assertJsonPath('reviewed_by', $this->teacher->id)->assertJsonPath('can_publish', true)
            ->assertJsonPath('published_at', null)->assertJsonPath('status', 'pending_review')->json('version');

        Sanctum::actingAs($this->student);
        $this->getJson($this->result)->assertAccepted()->assertJsonMissingPath('questions')
            ->assertJsonMissingPath('score')->assertJsonMissingPath('instructor_feedback');
        $this->course->enrollments()->where('user_id', $this->student->id)->update(['completed_at' => now()]);
        $this->getJson('/api/my-certificates')->assertOk()->assertJsonCount(0, 'certificates');
        Sanctum::actingAs($this->teacher);
        $published = $this->postJson($this->review.'/publish', ['version' => $approved])->assertOk()
            ->assertJsonPath('status', 'completed')->assertJsonPath('can_publish', false)->json('version');
        $this->postJson($this->review.'/publish', ['version' => $published])->assertConflict();
        Sanctum::actingAs($this->student);
        $this->getJson($this->result)->assertOk()->assertJsonPath('instructor_feedback', 'Good progress')
            ->assertJsonPath('questions.1.instructor_feedback', 'Check negatives')
            ->assertJsonPath('questions.1.earned_marks', '3.95')->assertJsonPath('score', 80)
            ->assertJsonMissingPath('questions.1.auto_marks')->assertDontSee('private-');
        $this->getJson('/api/my-certificates')->assertOk()->assertJsonPath('certificates.0.final_score', 80);
        Http::assertNothingSent();
    }

    public function test_changes_revoke_approval_and_zero_and_null_are_distinct(): void
    {
        $version = $this->version();
        $approved = $this->postJson($this->review.'/approve', ['version' => $version])->assertOk()->json('version');
        $zero = $this->adjust($approved, 0);
        $this->assertNull($zero['reviewed_at']);
        $this->assertNull($zero['reviewed_by']);
        $this->assertSame('0.00', $zero['questions'][1]['override_marks']);
        $this->assertSame(40, $zero['score']);
        $this->postJson($this->review.'/publish', ['version' => $zero['version']])->assertConflict();
        $this->patchJson($this->review, ['version' => $approved, 'instructor_feedback' => 'stale'])->assertConflict();
        $reset = $this->adjust($zero['version'], null);
        $this->assertNull($reset['questions'][1]['override_marks']);
        $this->assertSame(70, $reset['score']);
        $this->assertSame('7.00', $reset['earned_marks']);
    }

    public function test_published_corrections_must_be_explicit_and_keep_the_original_publication_time(): void
    {
        $this->attempt->update(['status' => 'completed', 'published_at' => now()->subDay()]);
        $version = $this->version();
        $this->patchJson($this->review, ['version' => $version, 'instructor_feedback' => 'Correction'])->assertConflict();
        $saved = $this->adjust($version, 6, ['confirm_published' => true, 'instructor_feedback' => 'Correction']);
        $this->assertSame(100, $saved['score']);
        $this->assertSame($this->teacher->id, $saved['reviewed_by']);
        $this->assertSame($this->attempt->fresh()->published_at->toISOString(), $saved['published_at']);
        $this->assertTrue($this->attempt->fresh()->published_at->eq(now()->subDay()));
        $this->getJson(str_replace('/review', '/grading', $this->review))
            ->assertJsonPath('questions.1.auto_marks', '3.00')->assertJsonPath('questions.1.earned_marks', '6.00');
        Sanctum::actingAs($this->student);
        $this->getJson($this->result)->assertOk()->assertJsonPath('score', 100)->assertJsonPath('instructor_feedback', 'Correction');
    }

    public function test_invalid_changes_cannot_modify_answers_scores_or_other_questions(): void
    {
        $version = $this->version();
        $item = ['question_id' => $this->code, 'override_marks' => 5];
        foreach ([
            [], ['score' => 100], ['questions' => [$item, $item]], ['questions' => [['question_id' => $this->code]]],
            ['questions' => [$item + ['auto_marks' => 6]]], ['questions' => [$item + ['student_answer' => 'overwritten']]],
            ['questions' => [['question_id' => $this->code, 'override_marks' => 6.01]]],
            ['questions' => [['question_id' => $this->code, 'override_marks' => -1]]],
            ['questions' => [['question_id' => $this->code, 'override_marks' => '1.255']]],
            ['instructor_feedback' => str_repeat('x', 5001)],
        ] as $invalid) {
            $this->patchJson($this->review, ['version' => $version] + $invalid)->assertUnprocessable();
        }
        $this->postJson($this->review.'/approve', ['version' => $version, 'score' => 100])->assertUnprocessable();
        $this->patchJson($this->review, ['version' => $version, 'questions' => [$item, ['question_id' => 999999, 'override_marks' => 1]]])
            ->assertNotFound();
        $this->assertSame($version, $this->version());
    }

    public function test_unfinished_grading_cannot_be_bypassed(): void
    {
        $this->attempt->update(['status' => 'grading']);
        $version = $this->version();
        $this->patchJson($this->review, ['version' => $version, 'instructor_feedback' => 'Early'])->assertConflict();
        $this->postJson($this->review.'/approve', ['version' => $version])->assertConflict();
        $this->attempt->update(['status' => 'pending_review']);
        $this->attempt->questions()->whereKey($this->code)->update(['auto_marks' => null]);
        $this->postJson($this->review.'/approve', ['version' => $this->version()])->assertConflict();
    }

    public function test_restoring_auto_marks_preserves_half_cent_rounding_and_the_original_pass_threshold(): void
    {
        $snapshot = $this->attempt->config_snapshot;
        $snapshot['settings']['total_marks'] = 2;
        $snapshot['settings']['pass_score'] = 76;
        $this->attempt->update(['config_snapshot' => $snapshot, 'earned_marks' => 1.51, 'score' => 75]);
        $this->attempt->questions()->where('order', 1)->update(['marks' => 1.01, 'auto_marks' => 1.01]);
        $this->attempt->questions()->where('order', 2)->update(['marks' => 0.99, 'auto_marks' => 0.50]);
        $saved = $this->adjust($this->version(), '0.51');
        $this->assertTrue($saved['passed']);
        $restored = $this->adjust($saved['version'], null);
        $this->assertSame('1.51', $restored['earned_marks']);
        $this->assertSame(75, $restored['score']);
        $this->assertFalse($restored['passed']);
    }

    public function test_feedback_only_edits_keep_marks_and_invalidate_approval(): void
    {
        $saved = $this->adjust($this->version(), '5.00', ['instructor_feedback' => 'Draft']);
        $approval = $this->postJson($this->review.'/approve', ['version' => $saved['version']])->assertOk()->json('version');
        $response = $this->patchJson($this->review, ['version' => $approval, 'instructor_feedback' => null,
            'questions' => [['question_id' => $this->code, 'instructor_feedback' => 'New note']],
        ])->assertOk()->assertJsonPath('instructor_feedback', null)->assertJsonPath('questions.1.instructor_feedback', 'New note')
            ->assertJsonPath('questions.1.override_marks', '5.00')->assertJsonPath('reviewed_at', null)
            ->assertJsonPath('score', 90);
        $this->assertSame($response->json('version'), $this->version());
        $this->postJson($this->review.'/publish', ['version' => $approval])->assertConflict();
    }
}
