<?php

namespace Tests\Feature\Student;

use App\Jobs\GradeQuizAttempt;
use App\Models\Course;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\QuizTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuizGradingTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $teacher;

    private QuizAttempt $attempt;

    private string $url;

    private string $instructor;

    private string $mode = 'normal';

    private int $polls = 0;

    private array $batches = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        config(['queue.default' => 'database', 'queue.connections.database.queue' => 'grading-test',
            'services.judge0.port' => 2358, 'services.judge0.token' => 'only-for-tests']);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->judge($request));
        $this->seed(QuizTestSeeder::class);
        $course = Course::where('title', 'Python Basics - Quiz Lab')->firstOrFail();
        $this->student = $course->students->first();
        $this->teacher = $course->instructor;
        $quiz = $course->sections->first()->quizzes()->create([
            'title' => 'Test', 'is_ai_generated' => true, 'is_published' => true,
            'questions_count' => 7, 'total_marks' => 14, 'pass_score' => 100,
        ]);
        $this->attempt = $quiz->attempts()->create([
            'status' => 'in_progress', 'started_at' => now(), 'expires_at' => now()->addMinutes(5),
            'user_id' => $this->student->id, 'config_snapshot' => [
                'course_id' => $course->id, 'settings' => ['title' => 'Quiz', 'questions_count' => 7,
                    'total_marks' => 14, 'pass_score' => 70, 'requires_review' => false, 'programming_language' => 'Python'],
            ],
        ]);
        $this->url = "/api/courses/$course->id/ai-quizzes/$quiz->id/attempts/{$this->attempt->id}";
        $this->instructor = "/api/instructor/quizzes/$quiz->id/attempts/{$this->attempt->id}/grading";
        $values = [0, false, "  2\r\n", [1, 0, 2], '+', 'print(1)', 'print(2)'];
        $keys = [['index' => 0], ['value' => false], ['value' => '  2'], ['indices' => [1, 0, 2]],
            ['value' => '+'], ['value' => 'private solution'], ['value' => 'private solution']];
        foreach (['mcq', 'true_false', 'predict_output', 'arrange_blocks', 'fill_code', 'write_code', 'debug_code'] as $i => $type) {
            $this->attempt->questions()->create([
                'order' => $i + 1, 'type' => $type, 'marks' => 2, 'question_text' => 'Question '.($i + 1),
                'options' => ['a', 'b', 'c'], 'starter_code' => 'print(1 ___ 1)',
                'correct_answer' => $keys[$i], 'student_answer' => ['revision' => 1, 'value' => $values[$i]],
                'test_cases' => $i < 4 ? null : [
                    ['stdin' => 'hidden input', 'expected_stdout' => '2'],
                    ['stdin' => '0', 'expected_stdout' => '0'],
                ],
            ]);
        }
        Sanctum::actingAs($this->student);
    }

    private function judge(Request $request)
    {
        $this->assertStringStartsWith('http://127.0.0.1:2358/', $request->url());
        $this->assertTrue($request->hasHeader('X-Auth-Token', 'only-for-tests'));
        if ($this->mode === 'offline') {
            return Http::response([], 503);
        }
        if (str_ends_with($request->url(), '/config_info')) {
            return Http::response(['enable_network' => $this->mode === 'unsafe', 'allow_enable_network' => false,
                'enable_batched_submissions' => true, 'max_submission_batch_size' => 4]);
        }
        if ($request->method() === 'POST') {
            $batch = $request['submissions'];
            $this->assertCount(4, $batch);
            foreach ($batch as $submission) {
                $this->assertSame(71, $submission['language_id']);
                $this->assertFalse($submission['enable_network']);
                $this->assertArrayNotHasKey('expected_output', $submission);
                $this->assertArrayNotHasKey('callback_url', $submission);
            }
            $this->batches[] = $batch;

            return Http::response(array_map(fn ($n) => ['token' => "private-token-$n"], range(0, 3)), 201);
        }
        $rows = [];
        foreach (['2', '0', "2\n", '1'] as $n => $output) {
            if ($this->mode === 'mismatch' && count($this->batches) <= 2 && $n === 1) {
                $output = 'inconsistent reference';
            }
            $status = match ($this->mode) {
                'stuck' => 1,
                'internal' => 13,
                'compile' => $n >= 2 ? 6 : 3,
                'bad_key' => $n === 0 ? 6 : 3,
                default => $this->polls === 0 ? 2 : 3,
            };
            $rows[] = ['token' => "private-token-$n", 'status_id' => $status, 'stdout' => base64_encode($output)];
        }
        $this->polls++;

        return Http::response(['submissions' => array_reverse($rows)]);
    }

    private function step(int $seconds = 3): void
    {
        $this->travel($seconds)->seconds();
        $job = Queue::pop();
        $this->assertNotNull($job);
        $this->assertStringNotContainsString('private', $job->getRawBody());
        $job->fire();
    }

    private function drain(): void
    {
        for ($i = 0; $i < 20 && Queue::size(); $i++) {
            $this->step();
        }
        $this->assertSame(0, Queue::size());
    }

    public function test_all_types_idempotency_partial_credit_and_published_result(): void
    {
        $this->getJson($this->url.'/result')->assertConflict();
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->assertSame(1, Queue::size());
        $this->step();
        $this->getJson($this->url.'/result')->assertAccepted()->assertJsonMissingPath('score')->assertDontSee('private');
        $this->drain();
        $this->assertCount(3, $this->batches);
        $this->assertSame('print(1 + 1)', base64_decode($this->batches[0][2]['source_code']));
        $this->assertSame('print(1)', base64_decode($this->batches[1][2]['source_code']));
        $this->getJson($this->url.'/result')->assertOk()->assertJsonPath('earned_marks', '11.00')
            ->assertJsonPath('score', 79)->assertJsonPath('passed', true)->assertJsonPath('questions.6.earned_marks', '1.00')
            ->assertJsonMissingPath('questions.0.correct_answer')->assertDontSee('private')->assertDontSee('hidden input');
        app()->call([new GradeQuizAttempt($this->attempt->id), 'handle']);
        $this->assertCount(3, $this->batches);
        Sanctum::actingAs($this->teacher);
        $this->getJson($this->instructor)->assertOk()->assertJsonPath('questions.4.grading.passed', 1)
            ->assertJsonPath('questions.4.grading.cases.1', 'wrong_output')->assertDontSee('private');
        $this->postJson($this->instructor.'/retry')->assertConflict();
    }

    public function test_python_function_without_driver_is_called_only_for_matching_integer_inputs(): void
    {
        $q = $this->attempt->questions()->where('type', 'fill_code')->firstOrFail();
        $q->update([
            'starter_code' => 'def multiply(a, b): ___ a*b',
            'correct_answer' => ['value' => 'return'],
            'student_answer' => ['value' => 'return'],
            'test_cases' => [['stdin' => '1 2', 'expected_stdout' => '2'], ['stdin' => '-1 0', 'expected_stdout' => '0']],
        ]);
        $this->attempt->questions()->where('type', 'debug_code')->firstOrFail()->update([
            'student_answer' => ['value' => 'def echo_number(n): return n'],
        ]);
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->drain();
        foreach ([0, 2] as $index) {
            $this->assertStringContainsString('print(multiply(*map(int, _lms_sys.stdin.read().split())))',
                base64_decode($this->batches[0][$index]['source_code']));
        }
        $this->assertSame('def echo_number(n): return n', base64_decode($this->batches[2][2]['source_code']));
    }

    public function test_literal_python_examples_use_stdin_without_changing_the_saved_code(): void
    {
        $fill = $this->attempt->questions()->where('type', 'fill_code')->firstOrFail();
        $starter = "a = 5\nb = 2\nprint(a ___ b)";
        $fill->update([
            'starter_code' => $starter,
            'test_cases' => [['stdin' => '1 1', 'expected_stdout' => '2'], ['stdin' => '0 0', 'expected_stdout' => '0']],
        ]);
        $debug = $this->attempt->questions()->where('type', 'debug_code')->firstOrFail();
        $debug->update([
            'starter_code' => "x = 7\nprint(x %/ 4)",
            'correct_answer' => ['value' => "x = 7\nprint(x % 4)"],
            'student_answer' => ['value' => "x=7\r\nprint(x % 4)"],
            'test_cases' => [['stdin' => '6', 'expected_stdout' => '2'], ['stdin' => '0', 'expected_stdout' => '0']],
        ]);
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->drain();
        foreach ([0, 2] as $i) {
            $this->assertStringContainsString("(a, b,) = map(int, _lms_sys.stdin.read().split())\nprint(a + b)",
                base64_decode($this->batches[0][$i]['source_code']));
            $this->assertStringContainsString("(x,) = map(int, _lms_sys.stdin.read().split())\nprint(x % 4)",
                base64_decode($this->batches[2][$i]['source_code']));
        }
        $this->assertSame($starter, $fill->fresh()->starter_code);
        $this->assertSame($debug->student_answer, $debug->fresh()->student_answer);
    }

    public function test_contradictory_outputs_require_individual_marks_and_explicit_approval_even_for_auto_release(): void
    {
        $this->mode = 'mismatch';
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->drain();
        $this->assertCount(3, $this->batches);
        $this->assertNull($this->attempt->fresh()->published_at);
        $this->getJson($this->url.'/result')->assertAccepted()->assertJsonPath('status', 'pending_review')
            ->assertJsonMissingPath('score')->assertJsonMissingPath('questions')->assertDontSee('reference_mismatch');
        $ids = $this->attempt->questions()->whereNull('auto_marks')->pluck('id')->all();
        $this->assertCount(2, $ids);
        Sanctum::actingAs($this->teacher);
        $this->getJson($this->instructor)->assertJsonMissingPath('score')->assertJsonPath('requires_review', true)
            ->assertJsonPath('questions.4.grading.state', 'manual_review')->assertJsonPath('questions.4.needs_manual_mark', true)
            ->assertJsonPath('questions.6.auto_marks', '1.00')->assertJsonPath('can_retry', false)->assertDontSee('private');
        $this->postJson($this->instructor.'/retry')->assertConflict();
        $review = str_replace('/grading', '/review', $this->instructor);
        $version = $this->getJson($review)->assertJsonPath('unmarked_question_ids', $ids)
            ->assertJsonPath('can_edit', true)->assertJsonPath('can_approve', false)->assertJsonMissingPath('score')->json('version');
        $first = $this->patchJson($review, ['version' => $version, 'questions' => [
            ['question_id' => $ids[0], 'override_marks' => 0],
        ]])->assertOk()->assertJsonPath('unmarked_question_ids', [$ids[1]])->assertJsonMissingPath('score')->json('version');
        $this->postJson($review.'/approve', ['version' => $first])->assertConflict();
        $this->postJson($review.'/publish', ['version' => $first])->assertConflict();
        $second = $this->patchJson($review, ['version' => $first, 'questions' => [
            ['question_id' => $ids[1], 'override_marks' => 1.5],
        ]])->assertOk()->assertJsonPath('earned_marks', '10.50')->assertJsonPath('score', 75)
            ->assertJsonPath('can_approve', true)->assertJsonPath('can_publish', false)->json('version');
        $approved = $this->postJson($review.'/approve', ['version' => $second])->assertOk()->json('version');
        $this->assertNull($this->attempt->fresh()->published_at);
        $published = $this->postJson($review.'/publish', ['version' => $approved])->assertOk()->json('version');
        $this->patchJson($review, ['version' => $published, 'confirm_published' => true, 'questions' => [
            ['question_id' => $ids[0], 'override_marks' => null],
        ]])->assertUnprocessable();
        Sanctum::actingAs($this->student);
        $this->getJson($this->url.'/result')->assertOk()->assertJsonPath('score', 75)
            ->assertJsonPath('questions.4.earned_marks', '0.00')->assertJsonPath('questions.5.earned_marks', '1.50');
    }

    public function test_expiry_and_review_policy_do_not_disclose_unpublished_grades(): void
    {
        $snapshot = $this->attempt->config_snapshot;
        $snapshot['settings']['requires_review'] = true;
        $this->attempt->update(['config_snapshot' => $snapshot]);
        $this->attempt->questions()->where('order', '>=', 5)->update(['student_answer' => null]);
        $this->attempt->questions()->where('order', 3)->first()->update(['student_answer' => ['value' => '2']]);
        $this->travel(6)->minutes();
        $this->getJson($this->url)->assertJsonPath('status', 'expired');
        $this->drain();
        $this->getJson($this->url.'/result')->assertAccepted()->assertJsonPath('status', 'pending_review')
            ->assertJsonMissingPath('score')->assertJsonMissingPath('questions')->assertJsonMissingPath('passed');
        $this->assertNull($this->attempt->fresh()->published_at);
        Sanctum::actingAs($this->teacher);
        $this->getJson($this->instructor)->assertOk()->assertJsonPath('earned_marks', '6.00')->assertJsonPath('passed', false);
        Http::assertNothingSent();
    }

    public function test_missing_runner_can_be_recovered_only_by_the_owner(): void
    {
        config(['services.judge0.token' => null]);
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->drain();
        $this->getJson($this->url.'/result')->assertAccepted()->assertJsonPath('delayed', true)->assertJsonMissingPath('score');
        $this->assertNull($this->attempt->questions[4]->auto_marks);
        $this->postJson($this->instructor.'/retry')->assertForbidden();
        Http::assertNothingSent();
        Sanctum::actingAs($this->attempt->quiz->quizzable->course->students->last());
        $this->getJson($this->url.'/result')->assertNotFound();
        Sanctum::actingAs(User::factory()->create(['role' => 'instructor', 'status' => 'active']));
        $this->getJson($this->instructor)->assertNotFound();
        $this->postJson($this->instructor.'/retry')->assertNotFound();
        Sanctum::actingAs($this->teacher);
        $this->getJson($this->instructor)->assertOk()->assertJsonPath('can_retry', true)
            ->assertJsonPath('questions.4.grading.reason', 'judge_not_configured');
        config(['services.judge0.token' => 'only-for-tests']);
        $this->mode = 'compile';
        $this->postJson($this->instructor.'/retry')->assertAccepted();
        $this->postJson($this->instructor.'/retry')->assertConflict();
        $this->drain();
        $this->assertSame('8.00', $this->attempt->fresh()->earned_marks);
    }

    public function test_attempt_lists_are_scoped_and_exclude_open_attempts_and_private_grading_data(): void
    {
        $list = '/api/instructor/quizzes/'.$this->attempt->quiz_id.'/attempts';
        $catalog = '/api/courses/'.$this->attempt->config_snapshot['course_id'].'/ai-quizzes';
        $this->getJson($list)->assertForbidden();
        $this->getJson($catalog)->assertJsonCount(0, 'quizzes.0.results');
        Sanctum::actingAs($this->teacher);
        $this->getJson($list)->assertJsonPath('total', 0);
        Sanctum::actingAs($this->student);
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->getJson($catalog)->assertJsonPath('quizzes.0.results.0.id', $this->attempt->id)
            ->assertJsonPath('quizzes.0.results.0.attempt_number', 1)
            ->assertJsonMissingPath('quizzes.0.results.0.score');
        Sanctum::actingAs(User::factory()->create(['role' => 'instructor', 'status' => 'active']));
        $this->getJson($list)->assertNotFound();
        Sanctum::actingAs($this->teacher);
        $this->getJson($list)->assertOk()->assertJsonPath('data.0.student_name', $this->student->name)
            ->assertJsonPath('data.0.id', $this->attempt->id)->assertDontSee('private')->assertDontSee('hidden input')
            ->assertJsonMissingPath('data.0.config_snapshot');
        $this->getJson($this->instructor)->assertJsonPath('can_retry', false);
        $this->travel(6)->minutes();
        $this->getJson($this->instructor)->assertJsonPath('can_retry', true);
        Sanctum::actingAs($this->student);
        $this->getJson($this->url.'/result')->assertAccepted()->assertJsonPath('delayed', true)
            ->assertJsonMissingPath('questions');
    }

    public function test_transient_outage_is_retried_with_no_grade_or_leaks(): void
    {
        $this->mode = 'offline';
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->step();
        $this->step(11);
        $this->step(21);
        $this->assertSame(0, Queue::size());
        $this->assertNull($this->attempt->fresh()->published_at);
        $this->assertEmpty($this->batches);
        $this->getJson($this->url.'/result')->assertAccepted()->assertJsonPath('delayed', true);
    }

    public function test_partial_marks_preserve_the_total_and_use_the_original_threshold(): void
    {
        $settings = $this->attempt->config_snapshot;
        $settings['settings']['pass_score'] = 75;
        $settings['settings']['total_marks'] = 1;
        $this->attempt->update(['config_snapshot' => $settings]);
        foreach (['0.10', '0.10', '0.10', '0.20', '0.15', '0.15', '0.20'] as $i => $marks) {
            $this->attempt->questions[$i]->update(['marks' => $marks]);
        }
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->drain();
        $this->getJson($this->url.'/result')->assertOk()->assertJsonPath('score', 75)
            ->assertJsonPath('earned_marks', '0.75')->assertJsonPath('passed', true);
        $this->assertEqualsWithDelta(0.75, $this->attempt->questions()->sum('auto_marks'), 0.0001);
    }

    public function test_unknown_language_does_not_send_student_code(): void
    {
        $snapshot = $this->attempt->config_snapshot;
        $snapshot['settings']['programming_language'] = 'unsupported';
        $this->attempt->update(['config_snapshot' => $snapshot]);
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->drain();
        Http::assertNothingSent();
        $this->assertSame('unsupported_language', $this->attempt->questions[4]->grading_results['reason']);
        $this->getJson($this->url.'/result')->assertAccepted()->assertJsonMissingPath('score');
    }

    public function test_sandbox_network_enabled_is_rejected_before_sending_code(): void
    {
        $this->mode = 'unsafe';
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->drain();
        $this->assertEmpty($this->batches);
        $this->assertSame('judge_configuration', $this->attempt->questions[4]->grading_results['reason']);
    }

    public function test_invalid_reference_or_internal_failure_never_penalizes_student(): void
    {
        $this->mode = 'bad_key';
        $this->postJson($this->url.'/submit', ['answers' => []])->assertOk();
        $this->drain();
        Sanctum::actingAs($this->teacher);
        foreach (['internal' => 'reference_failed', 'stuck' => 'judge_internal_error'] as $mode => $reason) {
            $this->getJson($this->instructor)->assertJsonPath('questions.4.grading.reason', $reason)
                ->assertJsonMissingPath('score')->assertJsonPath('questions.4.auto_marks', null);
            $this->mode = $mode;
            $this->postJson($this->instructor.'/retry')->assertAccepted();
            $this->step();
            $this->getJson($this->instructor)->assertDontSee('private-token');
            $this->step();
        }
        $this->step(121);
        $this->getJson($this->instructor)->assertJsonPath('questions.4.grading.reason', 'judge_timeout')
            ->assertJsonPath('questions.4.auto_marks', null);
    }
}
