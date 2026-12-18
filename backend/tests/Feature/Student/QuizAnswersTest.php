<?php

namespace Tests\Feature\Student;

use App\Jobs\ExpireQuizAttempt;
use App\Models\Course;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\QuizTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuizAnswersTest extends TestCase
{
    use RefreshDatabase;

    private QuizAttempt $attempt;

    private User $student;

    private Course $course;

    private string $url;

    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        Http::preventStrayRequests();
        $this->seed(QuizTestSeeder::class);
        $this->course = Course::where('title', 'Python Basics - Quiz Lab')->firstOrFail();
        $this->student = $this->course->students->first();
        $quiz = $this->course->sections->first()->quizzes()->create([
            'title' => 'Quiz', 'is_ai_generated' => true, 'is_published' => true, 'questions_count' => 7,
        ]);
        $this->attempt = $quiz->attempts()->create([
            'user_id' => $this->student->id,
            'status' => 'in_progress', 'started_at' => now(), 'expires_at' => now()->addMinutes(5),
            'config_snapshot' => ['course_id' => $this->course->id, 'settings' => [
                'title' => 'Quiz', 'questions_count' => 7, 'generation_blueprint' => ['private'],
            ]],
        ]);
        foreach (['mcq', 'true_false', 'predict_output', 'fill_code', 'write_code', 'debug_code', 'arrange_blocks'] as $i => $type) {
            $this->ids[$type] = $this->attempt->questions()->create([
                'order' => $i + 1, 'type' => $type, 'question_text' => 'Question '.($i + 1), 'marks' => 1,
                'options' => in_array($type, ['mcq', 'arrange_blocks']) ? ['a', 'b', 'c'] : null,
                'correct_answer' => ['value' => 'private'], 'explanation' => 'private', 'test_cases' => ['private'],
            ])->id;
        }
        $this->url = "/api/courses/{$this->course->id}/ai-quizzes/{$quiz->id}/attempts/{$this->attempt->id}";
    }

    private function answer(string $type, mixed $value, int $revision = 0): array
    {
        return ['question_id' => $this->ids[$type], 'revision' => $revision, 'value' => $value];
    }

    public function test_round_trip_all_types_including_false_zero_and_exact_whitespace(): void
    {
        Sanctum::actingAs($this->student);
        $values = [0, false, "  0 \n", ' + ', "  def f():\r\n    return 0\r\n", "\tprint('hi')\n", [2, 0, 1]];
        $answers = array_map(fn ($type, $value) => $this->answer($type, $value), array_keys($this->ids), $values);
        $this->putJson($this->url.'/answers', compact('answers'))->assertOk()
            ->assertJsonPath('answered_count', 7)->assertJsonCount(7, 'saved')->assertDontSee('private');
        $response = $this->getJson($this->url)->assertOk()->assertDontSee('private')
            ->assertJsonMissingPath('questions.0.correct_answer')->assertJsonMissingPath('questions.1.test_cases');
        $this->assertSame($values, array_column($response->json('questions'), 'student_answer'));
        $this->assertSame(array_fill(0, 7, 1), array_column($response->json('questions'), 'revision'));
        $this->assertSame($values[4], $this->attempt->questions[4]->student_answer['value']);
        $this->assertSame($this->attempt->config_snapshot, $this->attempt->fresh()->config_snapshot);
        Http::assertNothingSent();
    }

    public function test_retries_revisions_and_clearing_an_answer(): void
    {
        Sanctum::actingAs($this->student);
        $path = $this->url.'/answers';
        $first = ['answers' => [$this->answer('true_false', false)]];
        $this->putJson($path, $first)->assertOk()->assertJsonPath('saved.0.revision', 1);
        $this->putJson($path, $first)->assertOk()->assertJsonPath('saved.0.revision', 1);
        $this->putJson($path, ['answers' => [$this->answer('true_false', true, 1)]])->assertOk()
            ->assertJsonPath('saved.0.revision', 2);
        $this->putJson($path, $first)->assertConflict();
        $this->putJson($path, ['answers' => [$this->answer('true_false', null, 2)]])->assertOk()
            ->assertJsonPath('saved.0.revision', 3)->assertJsonPath('answered_count', 0);
        $this->getJson($this->url)->assertJsonPath('questions.1.student_answer', null)
            ->assertJsonPath('questions.1.revision', 3);
        $this->putJson($path, $first)->assertConflict();
    }

    public function test_malformed_answers_and_grade_injection_are_rejected_atomically(): void
    {
        Sanctum::actingAs($this->student);
        $first = $this->answer('mcq', 0);
        $path = $this->url.'/answers';
        foreach ([
            $this->answer('mcq', '0'), $this->answer('mcq', 3), $this->answer('true_false', 0),
            $this->answer('predict_output', true), $this->answer('write_code', str_repeat('x', 65537)),
            $this->answer('arrange_blocks', [0, 1]), $this->answer('arrange_blocks', [1, 1, 2]),
            $this->answer('arrange_blocks', [0, 1, '2']), $this->answer('arrange_blocks', [0, 1, 3]),
            $this->answer('fill_code', " \t"), $this->answer('debug_code', ['hidden' => 'x']),
            $first + ['marks' => 100], ['question_id' => $this->ids['mcq'], 'revision' => 0],
        ] as $bad) {
            $this->putJson($path, ['answers' => [$bad]])->assertUnprocessable();
        }
        $this->putJson($path, ['answers' => [$first, $first]])->assertUnprocessable();
        $this->putJson($path, ['answers' => []])->assertUnprocessable();
        $this->postJson($this->url.'/submit', ['score' => 100])->assertUnprocessable();
        $this->call('POST', $this->url.'/submit', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], '{"answers":')->assertUnprocessable();
        $this->postJson($this->url.'/submit', ['answers' => [$first, $this->answer('true_false', 'false')]])
            ->assertUnprocessable();
        $this->assertNull($this->attempt->questions->first()->student_answer);
        $this->assertSame('in_progress', $this->attempt->fresh()->status);
    }

    public function test_submission_saves_last_changes_once_and_blocks_late_updates(): void
    {
        Sanctum::actingAs($this->student);
        $this->putJson($this->url.'/answers', ['answers' => [$this->answer('mcq', 2)]])->assertOk();
        $final = ['answers' => [$this->answer('write_code', 'print(1)')]];
        $receipt = $this->postJson($this->url.'/submit', $final)->assertOk()->assertJsonPath('status', 'submitted')
            ->assertJsonPath('answered_count', 2)->assertJsonMissingPath('score')->assertDontSee('private');
        $this->travel(10)->minutes();
        app()->call([new ExpireQuizAttempt($this->attempt->id), 'handle']);
        $this->postJson($this->url.'/submit', $final)->assertOk()->assertJsonPath('submitted_at', $receipt->json('submitted_at'));
        $this->putJson($this->url.'/answers', $final)->assertConflict();
        $this->postJson($this->url.'/submit', ['answers' => [$this->answer('fill_code', 'x')]])->assertConflict();
        $this->getJson($this->url)->assertJsonPath('status', 'submitted')->assertJsonMissingPath('questions');
        $this->assertNull($this->attempt->fresh()->published_at);
    }

    public function test_empty_submission_and_conflicting_final_batch(): void
    {
        Sanctum::actingAs($this->student);
        $this->putJson($this->url.'/answers', ['answers' => [$this->answer('mcq', 2)]])->assertOk();
        $this->postJson($this->url.'/submit', ['answers' => [
            $this->answer('write_code', 'print(3)'), $this->answer('mcq', 1),
        ]])->assertConflict();
        $this->assertNull($this->attempt->questions[4]->student_answer);
        $this->post($this->url.'/submit', [], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('answered_count', 1)->assertJsonPath('status', 'submitted');
    }

    public function test_expiry_preserves_only_previously_saved_drafts_without_a_worker(): void
    {
        Sanctum::actingAs($this->student);
        $this->putJson($this->url.'/answers', ['answers' => [$this->answer('true_false', false)]])->assertOk();
        $this->travel(5)->minutes();
        $late = ['answers' => [$this->answer('true_false', true, 1)]];
        $this->putJson($this->url.'/answers', $late)->assertConflict()->assertJsonPath('status', 'expired');
        $this->postJson($this->url.'/submit', $late)->assertConflict();
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk()->assertJsonPath('status', 'expired');
        $this->attempt->refresh();
        $this->assertTrue($this->attempt->expires_at->eq($this->attempt->submitted_at));
        $this->assertFalse($this->attempt->questions[1]->student_answer['value']);
        $this->getJson($this->url)->assertJsonMissingPath('questions');
    }

    public function test_ownership_enrollment_publication_and_question_scope(): void
    {
        $path = $this->url.'/answers';
        $data = ['answers' => [$this->answer('mcq', 1)]];
        $this->putJson($path, $data)->assertUnauthorized();
        Sanctum::actingAs($this->course->instructor);
        $this->postJson($this->url.'/submit', $data)->assertForbidden();
        Sanctum::actingAs($this->course->students->last());
        $this->putJson($path, $data)->assertNotFound();
        $this->postJson($this->url.'/submit', $data)->assertNotFound();
        Sanctum::actingAs($this->student);
        $other = $this->attempt->replicate();
        $other->attempt_number = 2;
        $other->save();
        $this->putJson($path, ['answers' => [['question_id' => $other->questions()->save(
            $this->attempt->questions[0]->replicate()
        )->id, 'value' => 0, 'revision' => 0]]])->assertNotFound();
        $this->attempt->update(['status' => 'generating']);
        $this->putJson($path, $data)->assertConflict();
        $this->attempt->update(['status' => 'in_progress']);
        $this->attempt->quiz->update(['is_published' => false]);
        $this->putJson($path, $data)->assertNotFound();
        $this->attempt->quiz->update(['is_published' => true]);
        $this->student->enrollments()->where('course_id', $this->course->id)->delete();
        $this->postJson($this->url.'/submit', $data)->assertNotFound();
    }
}
