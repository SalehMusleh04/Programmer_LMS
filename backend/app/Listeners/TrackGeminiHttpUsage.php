<?php

namespace App\Listeners;

use App\Http\Controllers\Api\Instructor\AIQuizController;
use App\Jobs\GenerateQuizQuestions;
use App\Services\Admin\AdminAiUsage;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Str;
use Throwable;
use WeakMap;

class TrackGeminiHttpUsage
{
    private static ?WeakMap $attempts = null;

    private static ?WeakMap $jobs = null;

    public function __construct(private readonly AdminAiUsage $usage) {}

    public function handleJobProcessing(JobProcessing $event): void
    {
        try {
            self::$jobs ??= new WeakMap;
            self::$jobs[$event->job] = $event->job->resolveName() === GenerateQuizQuestions::class;
        } catch (Throwable) {
            // Monitoring must never interrupt a worker.
        }
    }

    public function handleWorkerLoop(Looping $event): void
    {
        self::$jobs = null;
    }

    public function handleJobFinished(JobProcessed|JobExceptionOccurred|JobFailed $event): void
    {
        if (self::$jobs !== null) {
            unset(self::$jobs[$event->job]);
        }
    }

    public function handleRequestSending(RequestSending $event): void
    {
        try {
            $feature = $this->feature();
            if ($feature === null) {
                return;
            }

            $request = $event->request->toPsrRequest();
            $uri = $request->getUri();
            if ($request->getMethod() !== 'POST' || $uri->getScheme() !== 'https'
                || $uri->getHost() !== 'generativelanguage.googleapis.com'
                || !preg_match('~^/v1beta/models/([a-zA-Z0-9._-]{1,120}):generateContent$~D', $uri->getPath(), $match)) {
                return;
            }

            self::$attempts ??= new WeakMap;
            $entry = [
                'feature' => $feature, 'operation' => 'generate', 'provider' => 'gemini',
                'model' => $match[1], 'attempt_id' => (string) Str::uuid(),
                'started_at' => now('UTC')->toIso8601String(), 'measurement' => 'http',
            ];
            self::$attempts[$request] = [$entry, hrtime(true)];
            $this->usage->record($entry + ['outcome' => 'unresolved', 'http_outcome' => 'unresolved']);
        } catch (Throwable) {
            // The quiz request still proceeds when telemetry is unavailable.
        }
    }

    public function handleResponseReceived(ResponseReceived $event): void
    {
        $this->finish($event->request->toPsrRequest(), $event->response);
    }

    public function handleConnectionFailed(ConnectionFailed $event): void
    {
        $this->finish($event->request->toPsrRequest(), null);
    }

    private function finish(object $key, ?Response $response): void
    {
        try {
            $attempt = self::$attempts[$key] ?? null;
            if ($attempt === null) {
                return;
            }

            unset(self::$attempts[$key]);
            [$entry, $started] = $attempt;
            $success = $response?->successful() ?? false;

            $this->usage->record($entry + [
                'outcome' => $success ? 'success' : 'failed',
                'finished_at' => now('UTC')->toIso8601String(),
                'response_ms' => round((hrtime(true) - $started) / 1e6, 2),
            ] + $this->usage->httpMetrics($response));
        } catch (Throwable) {
            // Never let logging change the provider response.
        }
    }

    private function feature(): ?string
    {
        $inJob = null;
        foreach (self::$jobs ?? [] as $matched) {
            $inJob = $matched;
        }
        if ($inJob !== null) {
            return $inJob ? 'student_quiz_generation' : null;
        }

        return request()->route()?->getActionName() === AIQuizController::class.'@generateBlueprint'
            ? 'instructor_quiz_blueprint' : null;
    }
}
