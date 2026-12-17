<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Quiz extends Model
{
    protected $table = 'quizzes';

    protected $fillable = [
        'quizzable_type',
        'quizzable_id',
        'title',
        'is_ai_generated',
        'pass_score',
        'difficulty',
        'questions_count',
        'question_types',
        'total_marks',
        'duration_minutes',
        'max_attempts',
        'is_published',
        'available_from',
        'available_until',
        'requires_review',
        'programming_language',
        'generation_blueprint',
    ];

    protected $hidden = ['generation_blueprint'];

    protected function casts(): array
    {
        return [
            'is_ai_generated' => 'boolean',
            'pass_score' => 'integer',
            'questions_count' => 'integer',
            'question_types' => 'array',
            'total_marks' => 'integer',
            'duration_minutes' => 'integer',
            'max_attempts' => 'integer',
            'is_published' => 'boolean',
            'available_from' => 'datetime',
            'available_until' => 'datetime',
            'requires_review' => 'boolean',
            'generation_blueprint' => 'array',
        ];
    }

    public function quizzable(): MorphTo // returns the Lesson, Section or Course
    {
        return $this->morphTo();
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
