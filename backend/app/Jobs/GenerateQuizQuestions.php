<?php

namespace App\Jobs;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\Student\QuizAttemptService;
use App\Services\Student\QuizQuestionGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use UnexpectedValueException;

class GenerateQuizQuestions implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 65;

    private const BATCH_SIZE = 10;

    // Queue identifiers only. No lesson text, solutions, credentials or student details.
    public function __construct(
        public int $attemptId,
        public string $generationId,
        public int $offset,
    ) {
    }

    public function handle(QuizAttemptService $attempts, QuizQuestionGenerator $generator): void
    {
        $attempt = QuizAttempt::find($this->attemptId);
        if (!$this->current($attempt)) {
            return;
        }

        // A worker coming back online must not spend quota or start a timer
        // for a generation already reported as timed out to the student.
        if ($attempts->status($attempt) === 'failed') {
            $this->reject('generation_timeout');

            return;
        }

        try {
            $lessons = $attempts->generationLessons($attempt, $attempt->quiz);
            $settings = $attempt->config_snapshot['settings'];
            $slots = array_slice($settings['generation_blueprint']['slots'], $this->offset, self::BATCH_SIZE);
            // One provider call per job, with no database locks held during the request.
            $rows = $generator->generate($settings, $lessons, $slots, $this->generationId);

            DB::transaction(function () use ($attempt, $attempts, $rows) {
                // Match the allocation lock order and serialize duplicate checks across students.
                $quiz = Quiz::lockForUpdate()->findOrFail($attempt->quiz_id);
                $current = QuizAttempt::lockForUpdate()->find($this->attemptId);
                if (!$this->current($current)) {
                    return;
                }
                $attempts->generationLessons($current, $quiz);
                $current->questions()->createMany($rows);
                $next = $this->offset + count($rows);
                if ($next < $quiz->questions_count) {
                    $current->touch();
                    Bus::dispatch(new self($current->id, $this->generationId, $next));

                    return;
                }
                $this->activate($current, $quiz);
            });
        } catch (HttpResponseException $exception) {
            $this->reject(match ($exception->getResponse()->getStatusCode()) {
                429 => 'quota_reached',
                502 => ($exception->getResponse()->getData(true)['code'] ?? null) === 'provider_rejected'
                    ? 'provider_rejected' : 'invalid_questions',
                default => 'provider_unavailable',
            });
        } catch (HttpExceptionInterface) {
            $this->reject('quiz_changed');
        } catch (UnexpectedValueException) {
            $this->reject('invalid_questions');
        }
    }

    private function current(?QuizAttempt $attempt): bool
    {
        return $attempt && $attempt->status === 'generating'
            && $attempt->config_snapshot['generation_id'] === $this->generationId
            && $attempt->questions()->count() === $this->offset;
    }

    private function activate(QuizAttempt $attempt, Quiz $quiz): void
    {
        $hashes = [];
        foreach ($attempt->questions()->get(['question_text', 'starter_code', 'options']) as $row) {
            $options = $row->options ?? [];
            sort($options, SORT_STRING);
            $text = preg_replace('/\s+/u', ' ', mb_strtolower($row->question_text));
            $hashes[] = hash('sha256', json_encode([$text, trim($row->starter_code ?? ''), $options], JSON_THROW_ON_ERROR));
        }
        sort($hashes);
        $digest = hash('sha256', implode('', $hashes));
        if (
            count(array_unique($hashes)) !== $quiz->questions_count ||
            $quiz->attempts()->where('config_snapshot->question_digest', $digest)->exists()
        ) {
            throw new UnexpectedValueException('Repeated questions.');
        }

        $start = now()->startOfSecond();
        $expires = $start->copy()->addMinutes($quiz->duration_minutes);
        if ($quiz->available_until && $quiz->available_until->lt($expires)) {
            $expires = $quiz->available_until;
        }
        abort_if($start->gte($expires), 409);
        $attempt->update([
            'config_snapshot' => $attempt->config_snapshot + ['question_digest' => $digest],
            'status' => 'in_progress',
            'started_at' => $start,
            'expires_at' => $expires,
        ]);
        Bus::dispatch((new ExpireQuizAttempt($attempt->id))->delay($expires));
    }

    public function failed(?Throwable $exception): void
    {
        $this->reject('generation_failed');
    }

    private function reject(string $reason): void
    {
        DB::transaction(function () use ($reason) {
            $attempt = QuizAttempt::lockForUpdate()->find($this->attemptId);
            if (!$this->current($attempt)) {
                return;
            }
            $attempt->questions()->delete();
            $attempt->update([
                'status' => 'failed',
                'config_snapshot' => $attempt->config_snapshot + ['failure' => $reason],
            ]);
            Log::warning('Quiz preparation failed.', [
                'attempt_id' => $this->attemptId,
                'offset' => $this->offset,
                'reason' => $reason,
            ]);
        });
    }
}