<?php

namespace App\Services\Student;

use App\Jobs\GradeQuizAttempt;
use App\Models\QuizAttemptQuestion;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizAnswerService
{
    public function __construct(private readonly QuizAttemptService $attempts) {}

    public function store(User $student, int $course, int $quiz, int $id, array $answers, bool $submit): array
    {
        return DB::transaction(function () use ($student, $course, $quiz, $id, $answers, $submit) {
            // Autosave and submission take the same locks in the same order.
            $attempt = $this->attempts->find($student, $course, $quiz, $id, lock: true);
            $now = now();
            if ($attempt->status === 'expired' || ($attempt->status === 'in_progress' && $attempt->expires_at?->lte($now))) {
                $this->attempts->expireIfDue($attempt->id);

                // Return instead of throwing so the expiry is committed even when a late edit is rejected.
                return ['id' => $id, 'status' => 'expired', 'submitted_at' => $attempt->expires_at,
                    'server_time' => $now, 'message' => 'Time has ended. Only previously saved answers count.'];
            }

            $closed = $attempt->submitted_at !== null;
            abort_unless(($submit && $closed) || (! $closed && $attempt->status === 'in_progress' && $attempt->expires_at),
                409, 'This attempt is not accepting answers.');

            $questions = $attempt->questions()->whereIn('id', array_column($answers, 'question_id'))
                ->lockForUpdate()->get(['id', 'type', 'options', 'student_answer'])->keyBy('id');
            $saved = [];
            foreach ($answers as $index => $answer) {
                $question = $questions->get($answer['question_id']);
                abort_unless($question, 404, 'Question not found for this attempt.');
                $value = $answer['value'];
                $this->validateValue($question, $value, $index);

                $current = $question->student_answer ?? ['revision' => 0, 'value' => null];
                $revision = $current['revision'];
                if ($current['value'] !== $value) {
                    abort_if($closed, 409, 'The attempt has already been submitted.');
                    abort_if($revision !== $answer['revision'], 409, 'A newer answer exists. Reload this attempt.');
                    $question->student_answer = ['revision' => ++$revision, 'value' => $value];
                    $question->save();
                }
                $saved[] = ['question_id' => $question->id, 'revision' => $revision];
            }

            if ($submit && ! $closed) {
                $attempt->update(['status' => 'submitted', 'submitted_at' => $now]);
                Bus::dispatch(new GradeQuizAttempt($id));
            }

            return $attempt->only(['id', 'status', 'submitted_at', 'expires_at']) + [
                'server_time' => $now,
                'answered_count' => $attempt->questions()->whereNotNull('student_answer->value')->count(),
                'saved' => $saved,
            ];
        });
    }

    private function validateValue(QuizAttemptQuestion $question, mixed $value, int $index): void
    {
        if ($value === null) {
            return; // Explicitly clear a draft, retaining its revision.
        }
        $count = count($question->options ?? []);
        $valid = match ($question->type) {
            'mcq' => is_int($value) && $value >= 0 && $value < $count,
            'true_false' => is_bool($value),
            'arrange_blocks' => is_array($value) && array_is_list($value) && count($value) === $count
                && $count > 0 && ! array_filter($value, fn ($i) => ! is_int($i) || $i < 0 || $i >= $count)
                && count(array_unique($value)) === $count,
            'predict_output', 'fill_code', 'write_code', 'debug_code' => is_string($value)
                && filled($value) && ! str_contains($value, "\0")
                && strlen($value) <= (in_array($question->type, ['write_code', 'debug_code'], true) ? 65536 : 16384),
            default => false,
        };
        if (! $valid) {
            throw ValidationException::withMessages(["answers.$index.value" => 'Invalid answer for this question type.']);
        }
    }
}
