<?php

namespace App\Services\Student;

use App\Models\QuizAttempt;
use App\Models\QuizAttemptQuestion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class QuizGrader
{
    private const PROGRAMS = ['fill_code', 'write_code', 'debug_code'];

    public function __construct(private readonly Judge0Client $judge) {}

    // A queue turn makes at most one submission batch or one poll. No DB lock during HTTP.
    public function advance(int $id): ?int
    {
        $attempt = QuizAttempt::find($id);
        if (! $attempt?->submitted_at || ! $attempt->config_snapshot || $attempt->published_at
            || ! in_array($attempt->status, ['submitted', 'expired', 'grading'], true)) {
            return null;
        }
        $settings = $attempt->config_snapshot['settings'] ?? [];
        if ($attempt->status !== 'grading') {
            $attempt->update(['status' => 'grading']);
        }

        $next = null;
        $questions = $attempt->questions()->whereNull('auto_marks')->get([
            'id', 'attempt_id', 'type', 'marks', 'grading_results', 'student_answer', 'correct_answer',
        ]);
        foreach ($questions as $question) {
            if (($question->grading_results['state'] ?? null) === 'blocked') {
                return null;
            }
            $value = $question->student_answer['value'] ?? null;
            if ($value === null) {
                $this->record($question, 0, 1, ['outcome' => 'unanswered']);
            } elseif (in_array($question->type, self::PROGRAMS, true)) {
                $next ??= $question;
            } else {
                $correct = $this->objective($question, $value);
                if ($correct === null) {
                    return $this->block($question, 'invalid_answer_key');
                }
                $this->record($question, (int) $correct, 1, ['outcome' => $correct ? 'correct' : 'incorrect']);
            }
        }

        if ($next) {
            try {
                return $this->program($next->refresh(), $settings['programming_language'] ?? '');
            } catch (GradingUnavailable $error) {
                $retries = $next->grading_results['retries'] ?? 0;
                if ($error->retryable && $retries < 2) {
                    $next->update(['grading_results' => ['retries' => $retries + 1] + ($next->grading_results ?? [])]);

                    return 10 * ($retries + 1);
                }

                return $this->block($next, $error->reason);
            }
        }

        $this->finish($attempt, $settings);

        return null;
    }

    private function objective(QuizAttemptQuestion $q, mixed $answer): ?bool
    {
        $key = $q->correct_answer;
        $expected = match ($q->type) {
            'mcq' => $key['index'] ?? null,
            'arrange_blocks' => $key['indices'] ?? null,
            'true_false', 'predict_output' => $key['value'] ?? null,
            default => null,
        };
        if ($expected === null || gettype($answer) !== gettype($expected)) {
            return null;
        }

        return $q->type === 'predict_output'
            ? $this->output($answer) === $this->output($expected)
            : $answer === $expected;
    }

    private function output(string $value): string
    {
        // Ignore platform line endings and one final newline, retain indentation and blank lines.
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return str_ends_with($value, "\n") ? substr($value, 0, -1) : $value;
    }

    private function program(QuizAttemptQuestion $q, string $language): ?int
    {
        $tests = $q->test_cases;
        $reference = $q->correct_answer['value'] ?? null;
        $solution = $q->student_answer['value'];
        if (! is_string($reference) || blank($reference) || ! is_array($tests)
            || ! array_is_list($tests) || count($tests) !== 2) {
            return $this->block($q, 'invalid_tests');
        }
        foreach ($tests as $test) {
            if (! is_string($test['stdin'] ?? null) || ! is_string($test['expected_stdout'] ?? null)) {
                return $this->block($q, 'invalid_tests');
            }
        }
        if ($tests[0]['stdin'] === $tests[1]['stdin']) {
            return $this->block($q, 'invalid_tests');
        }
        if ($q->type === 'fill_code') {
            if (substr_count($q->starter_code ?? '', '___') !== 1) {
                return $this->block($q, 'invalid_template');
            }
            $reference = str_replace('___', $reference, $q->starter_code);
            $solution = str_replace('___', $solution, $q->starter_code);
        }

        $work = $q->grading_results;
        if (! isset($work['tokens'])) {
            $tokens = $this->judge->submit($language, $reference, $solution, $tests);
            $q->update(['grading_results' => ['state' => 'running', 'tokens' => $tokens, 'started' => now()->timestamp]]);

            return 2;
        }
        if (now()->timestamp - $work['started'] >= 120) {
            return $this->block($q, 'judge_timeout');
        }
        $results = $this->judge->results($work['tokens']);
        if ($results === null) {
            return 2;
        }

        $outcomes = [];
        foreach ($tests as $i => $test) {
            $expected = $this->output($test['expected_stdout']);
            if ($results[$i]['status'] !== 3 || $this->output($results[$i]['output']) !== $expected) {
                return $this->block($q, 'reference_failed');
            }
            $run = $results[$i + count($tests)];
            $outcomes[] = match ($run['status']) {
                3 => $this->output($run['output']) === $expected ? 'passed' : 'wrong_output',
                4 => 'wrong_output',
                5 => 'time_limit',
                6 => 'compile_error',
                default => 'runtime_error',
            };
        }
        $passed = count(array_keys($outcomes, 'passed', true));
        $this->record($q, $passed, count($tests), ['outcome' => 'tested', 'cases' => $outcomes]);

        return 0;
    }

    private function block(QuizAttemptQuestion $q, string $reason): ?int
    {
        $q->update(['grading_results' => ['state' => 'blocked', 'reason' => $reason]]);
        Log::warning('Quiz grading paused.', ['attempt_id' => $q->attempt_id, 'question_id' => $q->id, 'reason' => $reason]);

        return null;
    }

    private function record(QuizAttemptQuestion $q, int $passed, int $total, array $details): void
    {
        $q->update([
            'auto_marks' => round((float) $q->marks * $passed / $total, 2),
            'grading_results' => ['state' => 'graded', 'passed' => $passed, 'total' => $total] + $details,
        ]);
    }

    private function finish(QuizAttempt $attempt, array $settings): void
    {
        DB::transaction(function () use ($attempt, $settings) {
            $locked = QuizAttempt::lockForUpdate()->findOrFail($attempt->id);
            if ($locked->status !== 'grading' || $locked->published_at) {
                return;
            }
            $rows = $locked->questions()->lockForUpdate()->get(['id', 'marks', 'auto_marks', 'grading_results']);
            $total = ($settings['total_marks'] ?? 0) * 100;
            if ($total <= 0 || count($rows) !== ($settings['questions_count'] ?? 0)
                || (int) round($rows->sum('marks') * 100) !== $total
                || ! isset($settings['pass_score'], $settings['requires_review'])
                || $rows->contains(fn ($q) => $q->auto_marks === null)) {
                throw new GradingUnavailable('invalid_snapshot');
            }

            // Carry half-cents between two-case questions instead of rounding every half up.
            $halfCents = $earned = 0;
            foreach ($rows as $row) {
                $result = $row->grading_results;
                $maximum = (int) round((float) $row->marks * 100);
                $halfCents += intdiv(2 * $maximum * $result['passed'], $result['total']);
                $cents = intdiv($halfCents + 1, 2) - $earned;
                if ((int) round((float) $row->auto_marks * 100) !== $cents) {
                    $row->update(['auto_marks' => $cents / 100]);
                }
                $earned += $cents;
            }

            // Match traditional quizzes: round the percentage once, then compare it to pass_score.
            $score = intdiv($halfCents * 100 + $total, 2 * $total);
            $review = $settings['requires_review'];
            $locked->update([
                'earned_marks' => $earned / 100, 'score' => $score,
                'passed' => $score >= $settings['pass_score'],
                'status' => $review ? 'pending_review' : 'completed',
                'published_at' => $review ? null : now(),
            ]);
        });
    }
}
