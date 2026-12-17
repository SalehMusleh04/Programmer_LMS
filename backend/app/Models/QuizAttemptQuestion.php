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
}
