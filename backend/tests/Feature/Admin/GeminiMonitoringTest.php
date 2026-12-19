<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Api\Instructor\AIQuizController;
use App\Jobs\GenerateQuizQuestions;
use App\Services\Admin\AdminAiUsage;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class GeminiMonitoringTest extends TestCase
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_http_events_correlate_retries_and_keep_sensitive_fields_out_of_telemetry(): void
    {
        $route = new \Illuminate\Routing\Route(['POST'], '/test', ['controller' => AIQuizController::class.'@generateBlueprint']);
        $route->setAction(['controller' => AIQuizController::class.'@generateBlueprint']);
        request()->setRouteResolver(fn () => $route);

        $records = [];
        $this->usage($records);
        Http::fake([self::URL => Http::sequence()->push(['provider_debug' => 'private'], 429)
            ->push(['usageMetadata' => ['promptTokenCount' => 25, 'candidatesTokenCount' => 4], 'content' => 'private'])]);

        $response = Http::withHeaders(['x-goog-api-key' => 'fake-credential'])
            ->retry(2, 0)->post(self::URL, ['prompt' => 'private']);
        $this->assertTrue($response->successful());
        $this->assertCount(4, $records);
        $this->assertSame($records[0]['attempt_id'], $records[1]['attempt_id']);
        $this->assertSame($records[2]['attempt_id'], $records[3]['attempt_id']);
        $this->assertNotSame($records[0]['attempt_id'], $records[2]['attempt_id']);
        $this->assertSame('instructor_quiz_blueprint', $records[3]['feature']);
        $this->assertSame('quota_limited', $records[1]['error_category']);
        $this->assertSame('2xx', $records[3]['http_outcome']);
        $this->assertSame(25, $records[3]['input_tokens']);
        $this->assertSame(4, $records[3]['output_tokens']);
        $this->assertGreaterThanOrEqual(0, $records[3]['response_ms']);
        $this->assertStringNotContainsString('fake-credential', json_encode($records));
        $this->assertStringNotContainsString('private', json_encode($records));
    }

    public function test_queue_context_clears_after_exception_and_tracking_fails_open(): void
    {
        $job = Mockery::mock(Job::class);
        $job->shouldReceive('payload')->andReturn([]);
        $job->shouldReceive('resolveName')->once()->andReturn(GenerateQuizQuestions::class);
        $records = [];
        $this->usage($records);
        Http::fake([self::URL => Http::response([], 200)]);
        event(new JobProcessing('sync', $job));
        Http::post(self::URL);
        event(new JobExceptionOccurred('sync', $job, new \RuntimeException('test')));
        Http::post(self::URL);
        $this->assertCount(2, $records);
        $this->assertSame('student_quiz_generation', $records[1]['feature']);
        $this->assertNull($records[1]['input_tokens']);

        $this->mock(AdminAiUsage::class, function ($mock) {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('log unavailable'));
            $mock->shouldReceive('httpMetrics')->andReturn([]);
        });
        $job->shouldReceive('resolveName')->once()->andReturn(GenerateQuizQuestions::class);
        event(new JobProcessing('sync', $job));
        $this->assertTrue(Http::post(self::URL)->successful());
        event(new JobExceptionOccurred('sync', $job, new \RuntimeException('test')));
    }

    public function test_connection_failure_is_reported_when_events_share_request_identity(): void
    {
        $job = Mockery::mock(Job::class);
        $job->shouldReceive('payload')->andReturn([]);
        $job->shouldReceive('resolveName')->once()->andReturn(GenerateQuizQuestions::class);
        $records = [];
        $this->usage($records);
        Http::fake([self::URL => Http::failedConnection()]);
        event(new JobProcessing('sync', $job));
        try {
            Http::post(self::URL);
            $this->fail('Expected a simulated connection failure.');
        } catch (ConnectionException) {
            $this->assertCount(2, $records);
            $this->assertSame('connection_failed', $records[1]['http_outcome']);
            $this->assertSame($records[0]['attempt_id'], $records[1]['attempt_id']);
        } finally {
            event(new JobExceptionOccurred('sync', $job, new \RuntimeException('test')));
        }
    }

    public function test_concurrent_requests_receive_distinct_attempt_ids(): void
    {
        $job = Mockery::mock(Job::class);
        $job->shouldReceive('payload')->andReturn([]);
        $job->shouldReceive('resolveName')->once()->andReturn(GenerateQuizQuestions::class);
        $records = [];
        $this->usage($records);
        Http::fake([self::URL => Http::sequence()->push([], 200)->push([], 500)]);
        event(new JobProcessing('sync', $job));
        try {
            Http::pool(fn ($pool) => [$pool->post(self::URL), $pool->post(self::URL)]);
        } finally {
            event(new JobExceptionOccurred('sync', $job, new \RuntimeException('test')));
        }
        $groups = collect($records)->groupBy('attempt_id');
        $this->assertCount(2, $groups);
        foreach ($groups as $attempt) {
            $this->assertCount(2, $attempt);
            $this->assertSame('unresolved', $attempt[0]['http_outcome']);
            $this->assertContains($attempt[1]['http_outcome'], ['2xx', '5xx']);
        }
    }
    private function usage(array &$records): void
    {
        $writer = new class extends AdminAiUsage
        {
            public array $records = [];

            public function record(array $fields): void
            {
                $this->records[] = $fields;
            }
        };
        $writer->records = &$records;
        $this->app->instance(AdminAiUsage::class, $writer);
    }
}
