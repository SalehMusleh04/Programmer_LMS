<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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
    ];

    protected function casts(): array
    {
        return [
            'is_ai_generated' => 'boolean',
            'pass_score' => 'integer',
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
