<?php

namespace Tests\Feature\Student;

use App\Models\Course;
use App\Models\CourseVersion;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Instructor\QuizBlueprintService;
use Database\Seeders\QuizTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AIQuizAttemptTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Lesson $lesson;

    private User $student;

    private Quiz $quiz;

    private string $root;

    private string $url;

    private string $mode = 'first';

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        config(['services.gemini.key' => 'fake-only', 'services.gemini.ca_bundle' => null,
            'queue.default' => 'database', 'queue.connections.database.queue' => 'quiz-tests']);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->provider($request));
        $this->seed(QuizTestSeeder::class);
        $this->course = Course::where('title', 'Python Basics - Quiz Lab')->firstOrFail();
        $this->lesson = $this->course->sections->first()->lessons->first();
        $this->student = $this->course->students->first();
        $this->root = '/api/courses/'.$this->course->id.'/ai-quizzes';
        $this->quiz = $this->lesson->quizzes()->create([
            'title' => 'Python', 'difficulty' => 'medium', 'is_ai_generated' => true,
            'question_types' => ['mcq' => 1, 'true_false' => 1, 'predict_output' => 1,
                'fill_code' => 1, 'write_code' => 1, 'debug_code' => 1, 'arrange_blocks' => 1],
            'programming_language' => 'Python', 'questions_count' => 7, 'total_marks' => 100,
            'is_published' => true, 'duration_minutes' => 30,
        ]);
        $this->url = $this->root.'/'.$this->quiz->id.'/attempts';
    }

    private function prepare(): void
    {
        app(QuizBlueprintService::class)->generate($this->course->instructor, $this->quiz->id, false);
        Sanctum::actingAs($this->student);
    }

    private function work(): void
    {
        $job = Queue::pop();
        $this->assertNotNull($job);
        $this->assertStringNotContainsString('Private explanation', $job->getRawBody());
        $job->fire();
    }

    private function provider(Request $request)
    {
        $payload = json_decode($request['contents'][0]['parts'][0]['text'], true);
        if (! isset($payload['variant'])) {
            $result = ['objectives' => array_map(fn ($slot) => [
                'order' => $slot['order'], 'topic' => 'Arithmetic', 'objective' => 'Private objective',
            ], $payload['slots'])];
        } else {
            $this->calls[] = $payload;
            $schema = $request['generationConfig']['responseJsonSchema'];
            $keys = array_map(fn ($slot) => 'q'.$slot['order'], $payload['slots']);
            $this->assertSame($keys, $schema['required']);
            if ($this->mode === 'rejected') {
                return Http::response(['error' => ['status' => 'INVALID_ARGUMENT', 'message' => 'Private error']], 400);
            }
            if ($this->mode === 'quota') {
                return Http::response('Private error', 429);
            }
            if ($this->mode === 'edited') {
                $this->lesson->update(['content' => 'Different lesson']);
            }
            $result = [];
            foreach ($payload['slots'] as $slot) {
                $key = 'q'.$slot['order'];
                $tests = ['input_pair' => 'integer', 'normal_stdout' => '9', 'boundary_stdout' => '2'];
                $result[$key] = [
                    'question_text' => $this->mode.' task '.$slot['order'],
                    'explanation' => 'Private explanation',
                ] + match ($slot['type']) {
                    'mcq' => ['correct_choice' => 'b', 'wrong_1' => 'a', 'wrong_2' => 'c', 'wrong_3' => 'd'],
                    'true_false' => ['answer' => false],
                    'predict_output' => ['code' => 'print(2)', 'answer' => '2'],
                    'fill_code' => ['before_blank' => 'print(int(input()) ', 'after_blank' => ' 2)',
                        'answer' => '+', 'program_tests' => $tests],
                    'write_code' => ['starter_code' => '# TODO', 'answer' => 'print(int(input()) + 2)',
                        'program_tests' => [
                            'input_pair' => 'custom', 'normal_stdin' => '37019', 'boundary_stdin' => '0',
                            'normal_stdout' => '37021', 'boundary_stdout' => '2',
                        ]],
                    'debug_code' => ['faulty_code' => 'print(int(input()) - 2)',
                        'answer' => 'print(int(input()) + 2)', 'program_tests' => $tests],
                    'arrange_blocks' => ['ordered_blocks' => ['x = 1', 'x += 1', 'print(x)']],
                };
                $this->assertEqualsCanonicalizing(array_keys($result[$key]), $schema['properties'][$key]['required']);
            }
            switch ($this->mode) {
                case 'bad_answer': $result['q1']['correct_choice'] = '';
                    break;
                case 'missing_tests': unset($result['q5']['program_tests']);
                    break;
                case 'single_case': unset($result['q4']['program_tests']['boundary_stdout']);
                    break;
                case 'same_inputs': $result['q5']['program_tests']['boundary_stdin'] = '37019';
                    break;
                case 'wrong_pair': $result['q6']['program_tests']['normal_stdin'] = '999';
                    break;
                case 'missing_code': unset($result['q5']['starter_code']);
                    break;
                case 'invalid_type': $result['q1']['type'] = 'write_code';
                    break;
                case 'bad_options': $result['q1']['wrong_1'] = ['answer' => 'exposed'];
                    break;
                case 'extra': $result['q1']['marks'] = 2000;
                    break;
                case 'duplicate': $result['q1']['wrong_1'] = $result['q1']['correct_choice'];
                    break;
                case 'truncated': array_pop($result);
                    break;
                case 'bad_boolean': $result['q2']['answer'] = 'true';
                    break;
                case 'bad_blank': $result['q4']['after_blank'] = '___';
                    break;
                case 'bad_blocks': $result['q7']['ordered_blocks'] = ['a', 'a', 'b'];
                    break;
                case 'solution_as_starter': $result['q6']['faulty_code'] = $result['q6']['answer'];
                    break;
            }
            $result = array_reverse($result, true);
        }

        return Http::response(['candidates' => [[
            'finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($result)]]],
        ]]]);
    }

    public function test_enrollment_role_course_and_publication_are_required(): void
    {
        $this->getJson($this->root)->assertUnauthorized();
        $this->postJson($this->url)->assertUnauthorized();
        Sanctum::actingAs($this->course->instructor);
        $this->postJson($this->url)->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']));
        $this->postJson($this->url)->assertNotFound();
        Sanctum::actingAs($this->student);
        $other = $this->course->replicate();
        $other->title = 'Other';
        $other->save();
        $other->enrollments()->create(['user_id' => $this->student->id]);
        $this->postJson("/api/courses/{$other->id}/ai-quizzes/{$this->quiz->id}/attempts")->assertNotFound();
        $this->quiz->update(['is_published' => false]);
        $this->postJson($this->url)->assertNotFound();
        $this->getJson($this->root)->assertOk()->assertJsonCount(0, 'quizzes');
        $this->quiz->update(['is_published' => true, 'is_ai_generated' => false]);
        $this->postJson($this->url)->assertNotFound();
        $this->assertSame(0, Queue::size());
        Http::assertNothingSent();
    }

    public function test_student_quiz_catalog_uses_the_enrolled_published_course_version(): void
    {
        $canonicalId = $this->course->id;
        $workspace = $this->course->replicate();
        $workspace->canonical_course_id = $canonicalId;
        $workspace->active_version_id = null;
        $workspace->status = 'draft';
        $workspace->save();

        $version = CourseVersion::create([
            'course_id' => $canonicalId,
            'version_course_id' => $workspace->id,
            'version_number' => 2,
            'status' => 'approved',
            'author_id' => $this->course->instructor_id,
            'activated_at' => now(),
        ]);
        $this->course->update(['active_version_id' => $version->id]);
        $this->student->enrollments()->where('course_id', $canonicalId)
            ->update(['course_version_id' => $version->id]);

        $versionSection = $workspace->sections()->create(['title' => 'Version section']);
        $versionLesson = $versionSection->lessons()->create([
            'type' => 'reading', 'title' => 'Version lesson', 'content' => 'Version-specific material',
        ]);
        $versionQuiz = $versionLesson->quizzes()->create([
            'title' => 'Version quiz', 'difficulty' => 'medium', 'is_ai_generated' => true,
            'question_types' => ['mcq' => 1], 'programming_language' => 'Python',
            'questions_count' => 1, 'total_marks' => 10, 'is_published' => true,
        ]);
        $passedVersionQuizzes = collect(range(1, 3))->map(function ($number) use ($versionLesson) {
            $quiz = $versionLesson->quizzes()->create([
                'title' => "Passed version quiz {$number}", 'difficulty' => 'medium', 'is_ai_generated' => true,
                'question_types' => ['mcq' => 1], 'programming_language' => 'Python',
                'questions_count' => 1, 'total_marks' => 10, 'is_published' => true,
            ]);
            $quiz->attempts()->create([
                'user_id' => $this->student->id, 'passed' => true, 'status' => 'completed', 'published_at' => now(),
            ]);

            return $quiz;
        });
        $finalQuiz = $workspace->quizzes()->create([
            'title' => 'Version final', 'difficulty' => 'medium', 'is_ai_generated' => true,
            'question_types' => ['mcq' => 1], 'programming_language' => 'Python',
            'questions_count' => 1, 'total_marks' => 10, 'is_published' => true,
        ]);
        app(QuizBlueprintService::class)->generate($this->course->instructor, $versionQuiz->id, false);

        Sanctum::actingAs($this->student);
        $this->getJson($this->root)->assertOk()->assertJsonPath('quizzes.0.id', $versionQuiz->id)
            ->assertJsonPath('quizzes.0.quizzable_type', 'lesson')
            ->assertJsonPath('quizzes.0.quizzable_id', $versionLesson->id)
            ->assertJsonPath('quizzes.4.id', $finalQuiz->id)
            ->assertJsonPath('quizzes.4.locked_reason', 'missing_blueprint');
        $this->postJson($this->root.'/'.$versionQuiz->id.'/attempts')
            ->assertAccepted()->assertJsonPath('status', 'generating');
    }

    public function test_database_queue_worker_prepares_questions_and_student_submits_a_saved_result(): void
    {
        $this->quiz->update([
            'question_types' => ['mcq' => 1], 'questions_count' => 1, 'total_marks' => 100,
        ]);
        $this->prepare();
        $attemptId = $this->postJson($this->url)->assertAccepted()
            ->assertJsonPath('status', 'generating')->assertJsonPath('started_at', null)->json('id');

        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => 'quiz-tests', '--once' => true,
            '--tries' => 1, '--timeout' => 65,
        ])->assertSuccessful();

        $ready = $this->getJson($this->url.'/'.$attemptId)->assertOk()
            ->assertJsonPath('status', 'in_progress')->assertJsonCount(1, 'questions')
            ->assertJsonMissingPath('questions.0.correct_answer');
        $questionId = $ready->json('questions.0.id');
        $this->assertNotNull(QuizAttempt::findOrFail($attemptId)->started_at);
        $this->assertNotNull(QuizAttempt::findOrFail($attemptId)->expires_at);
        $this->postJson($this->url.'/'.$attemptId.'/submit', ['answers' => [[
            'question_id' => $questionId, 'value' => 0, 'revision' => 0,
        ]]])->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('answered_count', 1);

        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => 'quiz-tests', '--once' => true,
            '--tries' => 1, '--timeout' => 65,
        ])->assertSuccessful();

        $record = QuizAttempt::findOrFail($attemptId);
        $this->assertSame('completed', $record->status);
        $this->assertNotNull($record->submitted_at);
        $this->assertContains($record->score, [0, 100]);
        $this->assertSame(0, $record->questions()->firstOrFail()->student_answer['value']);
        $this->getJson($this->url.'/'.$attemptId.'/result')->assertOk()
            ->assertJsonPath('status', 'completed')->assertJsonPath('score', $record->score);
    }

    public function test_availability_missing_or_outdated_plan_prevents_start(): void
    {
        Sanctum::actingAs($this->student);
        $this->getJson($this->root)->assertJsonPath('quizzes.0.locked_reason', 'missing_blueprint');
        $this->postJson($this->url)->assertConflict();
        $this->quiz->update(['available_from' => now()->addHour()]);
        $this->postJson($this->url)->assertForbidden();
        $this->quiz->update(['available_from' => null, 'available_until' => now()]);
        $this->postJson($this->url)->assertForbidden();
        $this->quiz->update(['available_until' => null]);
        $this->prepare();
        $this->lesson->update(['content' => 'Edited lesson']);
        $this->postJson($this->url)->assertConflict();
        $this->assertSame(0, $this->quiz->attempts()->count());
        $this->assertSame(0, Queue::size());
    }

    public function test_seven_types_are_stable_private_and_owned(): void
    {
        $this->prepare();
        $this->getJson($this->root)->assertOk()->assertDontSee('Private objective');
        $id = $this->postJson($this->url, ['user_id' => 99, 'marks' => 900, 'duration_minutes' => 800])
            ->assertAccepted()->assertJsonPath('status', 'generating')->assertJsonMissingPath('questions')
            ->assertJsonPath('started_at', null)->json('id');
        $url = $this->url.'/'.$id;
        $this->postJson($this->url)->assertAccepted()->assertJsonPath('id', $id);
        $this->getJson($url)->assertAccepted();
        $this->assertSame(1, Queue::size());
        $this->travel(35)->seconds();
        $this->work();
        $this->assertSame(0, Queue::pendingSize());
        $this->assertSame(1, Queue::delayedSize());
        $response = $this->getJson($url)->assertOk()->assertJsonPath('status', 'in_progress')
            ->assertJsonCount(7, 'questions')->assertJsonPath('quiz.duration_minutes', 30)
            ->assertJsonPath('quiz.total_marks', 100)->assertJsonPath('questions.0.type', 'mcq');
        foreach (['config_snapshot', 'correct_answer', 'explanation', 'test_cases', 'expected_stdout',
            'Private objective', '37019', 'print(int(input()) + 2)', 'fake-only', 'variant'] as $secret) {
            $response->assertDontSee($secret, false);
        }
        $this->assertStringNotContainsString($this->student->email, json_encode($this->calls));
        $this->assertSame([$this->lesson->id], array_column($this->calls[0]['lessons'], 'id'));
        $attempt = QuizAttempt::findOrFail($id);
        $this->assertTrue($attempt->started_at->eq(now()));
        $this->assertTrue($attempt->expires_at->eq(now()->addMinutes(30)));
        $rows = $attempt->questions;
        $this->assertSame(10000, $rows->sum(fn ($q) => (int) round($q->marks * 100)));
        $this->assertSame('b', $rows[0]->options[$rows[0]->correct_answer['index']]);
        $this->assertFalse($rows[1]->correct_answer['value']);
        $this->assertSame('2', $rows[2]->correct_answer['value']);
        $this->assertSame('print(int(input()) ___ 2)', $rows[3]->starter_code);
        $this->assertSame('+', $rows[3]->correct_answer['value']);
        foreach ([3, 4, 5] as $index) {
            $this->assertCount(2, $rows[$index]->test_cases);
            $this->assertNotEmpty($rows[$index]->starter_code);
        }
        $this->assertSame(['7', '0'], array_column($rows[3]->test_cases, 'stdin'));
        $this->assertSame(['37019', '0'], array_column($rows[4]->test_cases, 'stdin'));
        $this->assertSame(['9', '2'], array_column($rows[5]->test_cases, 'expected_stdout'));
        $blocks = ['x = 1', 'x += 1', 'print(x)'];
        $this->assertNotSame($blocks, $rows[6]->options);
        $this->assertSame($blocks, array_map(fn ($i) => $rows[6]->options[$i], $rows[6]->correct_answer['indices']));
        $this->quiz->update(['title' => 'Edited', 'generation_blueprint' => null, 'duration_minutes' => 1]);
        $this->getJson($url)->assertOk()->assertJsonPath('quiz.title', 'Python')
            ->assertJsonPath('questions', $response->json('questions'));
        $this->postJson($this->url)->assertOk()->assertJsonPath('id', $id);
        $this->getJson($this->root)->assertJsonPath('quizzes.0.active_attempt_id', $id);
        Sanctum::actingAs($this->course->students->last());
        $this->getJson($url)->assertNotFound();
        $this->assertCount(1, $this->calls);
    }

    public function test_retake_is_distinct_and_expired_attempts_count_towards_limit(): void
    {
        $this->quiz->update(['max_attempts' => 2, 'duration_minutes' => 1]);
        $this->prepare();
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->work();
        $question = QuizAttempt::findOrFail($id)->questions()->firstOrFail();
        $this->putJson($this->url.'/'.$id.'/answers', ['answers' => [
            ['question_id' => $question->id, 'value' => 0, 'revision' => 0],
        ]])->assertOk()->assertJsonPath('answered_count', 1);
        $this->travel(1)->minute();
        $this->work();
        $this->assertSame('expired', QuizAttempt::findOrFail($id)->status);
        $this->assertTrue(QuizAttempt::findOrFail($id)->submitted_at->eq(now()));
        $this->assertSame(0, $question->fresh()->student_answer['value']);
        $this->getJson($this->url.'/'.$id)->assertOk()->assertJsonPath('status', 'expired')->assertJsonMissingPath('questions');
        $this->work();
        $this->assertSame('completed', QuizAttempt::findOrFail($id)->status);
        $this->mode = 'second';
        $next = $this->postJson($this->url)->assertAccepted()->assertJsonPath('attempt_number', 2)->json('id');
        $this->work();
        $this->assertNotSame($id, $next);
        $this->assertNotSame($this->calls[0]['variant'], $this->calls[1]['variant']);
        $this->getJson($this->url.'/'.$next)->assertJsonPath('questions.0.question_text', 'second task 1');
        $this->travel(61)->seconds();
        $this->postJson($this->url)->assertForbidden();
        $this->getJson($this->root)->assertJsonPath('quizzes.0.locked_reason', 'attempt_limit');
    }

    public function test_duplicate_quiz_across_students_is_rejected_and_retry_is_free(): void
    {
        $this->prepare();
        $this->postJson($this->url)->assertAccepted();
        $this->work();
        Sanctum::actingAs($this->course->students->last());
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('status', 'failed')->assertJsonMissingPath('questions');
        $this->assertSame(0, QuizAttempt::find($id)->questions()->count());
        $this->getJson($this->root)->assertJsonPath('quizzes.0.attempts_used', 0);
        $this->mode = 'different';
        $this->postJson($this->url)->assertAccepted()->assertJsonPath('id', $id)->assertJsonPath('attempt_number', 1);
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('questions.0.question_text', 'different task 1');
    }

    public function test_multiple_batches_are_private_and_failed_batches_clean_up(): void
    {
        $this->quiz->update(['question_types' => [
            'mcq' => 4, 'true_false' => 2, 'predict_output' => 2, 'fill_code' => 1,
            'write_code' => 2, 'debug_code' => 2, 'arrange_blocks' => 2,
        ], 'questions_count' => 15]);
        $this->prepare();
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertAccepted()->assertJsonMissingPath('questions')->assertJsonPath('started_at', null);
        $this->mode = 'quota';
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('reason', 'quota_reached')->assertDontSee('Private error');
        $this->assertSame(0, QuizAttempt::find($id)->questions()->count());
        $this->mode = 'ok';
        $this->postJson($this->url)->assertAccepted();
        $this->work();
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertOk()->assertJsonCount(15, 'questions')
            ->assertJsonPath('questions.14.order', 15)->assertDontSee('program_tests')->assertDontSee('normal_stdout');
        $questions = QuizAttempt::findOrFail($id)->questions;
        $this->assertSame(10, $questions->sum(fn ($q) => count($q->test_cases ?? [])));
    }

    public function test_worker_restarting_after_timeout_does_not_generate_or_consume_an_attempt(): void
    {
        $this->prepare();
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->travel(5)->minutes();
        $this->work();
        $this->assertEmpty($this->calls);
        $this->assertDatabaseHas('quiz_attempts', ['id' => $id, 'status' => 'failed', 'started_at' => null]);
        $this->getJson($this->url.'/'.$id)->assertJsonPath('reason', 'generation_timeout');
        $this->getJson($this->root)->assertJsonPath('quizzes.0.attempts_used', 0);
        $this->postJson($this->url)->assertAccepted()->assertJsonPath('id', $id);
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('status', 'in_progress');
    }

    public function test_stale_jobs_cannot_write_into_retried_attempts(): void
    {
        $this->prepare();
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->travel(6)->minutes();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('reason', 'generation_timeout');
        $this->postJson($this->url)->assertAccepted()->assertJsonPath('id', $id);
        $this->work();
        $this->assertEmpty($this->calls);
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('status', 'in_progress');
    }

    public function test_edit_during_generation_discards_questions(): void
    {
        $this->prepare();
        $this->mode = 'edited';
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('reason', 'quiz_changed')->assertJsonMissingPath('questions');
        $this->assertSame(0, QuizAttempt::find($id)->questions()->count());
    }

    public function test_revoked_enrollment_blocks_the_queued_request_before_gemini(): void
    {
        $this->prepare();
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->student->enrollments()->where('course_id', $this->course->id)->delete();
        $this->work();
        $this->assertEmpty($this->calls);
        $this->assertSame('failed', QuizAttempt::findOrFail($id)->status);
        $this->getJson($this->url.'/'.$id)->assertNotFound();
    }

    public function test_section_scope_at_maximum_count_and_minimum_marks(): void
    {
        $this->quiz->quizzable()->associate($this->lesson->section);
        $this->quiz->update(['question_types' => ['mcq' => 100], 'questions_count' => 100, 'total_marks' => 1]);
        $this->prepare();
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        for ($batch = 0; $batch < 10; $batch++) {
            $this->work();
        }
        $this->assertSame(0, Queue::pendingSize());
        $this->assertCount(10, $this->calls);
        $this->assertSame([$this->lesson->id], array_column($this->calls[0]['lessons'], 'id'));
        $this->getJson($this->url.'/'.$id)->assertOk()->assertJsonCount(100, 'questions')
            ->assertJsonPath('questions.99.order', 100)->assertJsonPath('questions.99.marks', '0.01');
    }

    public function test_course_prerequisites_and_closing_time(): void
    {
        $this->quiz->quizzable()->associate($this->course);
        $this->quiz->update(['available_until' => now()->addMinutes(3)]);
        $this->prepare();
        $this->getJson($this->root)->assertJsonPath('quizzes.0.locked_reason', 'final_locked');
        $this->postJson($this->url)->assertForbidden();
        for ($i = 1; $i <= 3; $i++) {
            $pre = $this->lesson->section->quizzes()->create(['title' => "Pre $i", 'is_ai_generated' => $i === 3,
                'is_published' => true]);
            $pass = $pre->attempts()->create(['user_id' => $this->student->id, 'passed' => true,
                'status' => 'completed']);
        }
        $this->postJson($this->url)->assertForbidden();
        $pass->update(['published_at' => now()]);
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->work();
        $this->assertTrue(QuizAttempt::find($id)->expires_at->eq(now()->addMinutes(3)));
        $this->travel(3)->minutes();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('status', 'expired')->assertJsonMissingPath('questions');
    }

    public function test_rejected_schema_has_a_safe_specific_error_and_does_not_use_an_attempt(): void
    {
        $this->prepare();
        $this->mode = 'rejected';
        $id = $this->postJson($this->url)->assertAccepted()->json('id');
        $this->work();
        $this->getJson($this->url.'/'.$id)->assertJsonPath('reason', 'provider_rejected')
            ->assertDontSee('Private error')->assertJsonMissingPath('questions');
        $this->getJson($this->root)->assertJsonPath('quizzes.0.attempts_used', 0);
    }

    public function test_invalid_model_responses_never_activate_an_attempt(): void
    {
        $this->prepare();
        foreach (['bad_answer', 'missing_tests', 'single_case', 'same_inputs', 'wrong_pair', 'missing_code',
            'invalid_type', 'bad_options', 'extra', 'duplicate', 'truncated', 'bad_boolean', 'bad_blank', 'bad_blocks', 'solution_as_starter'] as $mode) {
            $this->mode = $mode;
            $id = $this->postJson($this->url)->assertAccepted()->json('id');
            $this->work();
            $this->getJson($this->url.'/'.$id)->assertJsonPath('reason', 'invalid_questions')->assertJsonMissingPath('questions');
            $this->assertSame(0, QuizAttempt::find($id)->questions()->count());
            $this->travel(65)->seconds();
        }
    }
}
