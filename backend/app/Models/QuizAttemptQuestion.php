<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAttemptQuestion extends Model
{
    protected $table = 'quiz_attempt_questions';

    protected $fillable = [
        'attempt_id',
        'type',
        'question_text',
        'options',
        'correct_answer',
        'explanation',
        'starter_code',
        'test_cases',
        'student_answer',
        'marks',
        'auto_marks',
        'override_marks',
        'grading_results',
        'instructor_feedback',
        'order',
    ];

    protected $hidden = [
        'correct_answer',
        'explanation',
        'test_cases',
        'grading_results',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'correct_answer' => 'array',
            'test_cases' => 'array',
            'student_answer' => 'array',
            'marks' => 'decimal:2',
            'auto_marks' => 'decimal:2',
            'override_marks' => 'decimal:2',
            'grading_results' => 'array',
            'order' => 'integer',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'attempt_id');
    }

    public function gradingSummary(): array
    {
        return array_intersect_key($this->grading_results ?? [], array_flip([
            'state', 'reason', 'outcome', 'passed', 'total', 'cases',
        ]));
    }

    public function manualGrading(): bool
    {
        return $this->auto_marks === null && ($this->grading_results['state'] ?? null) === 'manual_review';
    }

    public function needsManualMark(): bool
    {
        return $this->manualGrading() && $this->override_marks === null;
    }

    public function automaticHalfCents(): int
    {
        $result = $this->grading_results;
        if (! isset($result['passed'], $result['total']) || ! in_array($result['total'], [1, 2], true)
            || ! is_int($result['passed']) || $result['passed'] < 0 || $result['passed'] > $result['total']) {
            return 2 * (int) round((float) $this->auto_marks * 100);
        }

        $maximum = (int) round((float) $this->marks * 100);

        return intdiv(2 * $maximum * $result['passed'], $result['total']);
    }
}
