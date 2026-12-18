<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizAttempt extends Model
{
    protected $table = 'quiz_attempts';

    protected $fillable = [
        'user_id',
        'quiz_id',
        'score',
        'passed',
        'ai_feedback',
        'submitted_at',
        'attempt_number',
        'status',
        'started_at',
        'expires_at',
        'config_snapshot',
        'earned_marks',
        'instructor_feedback',
        'reviewed_by',
        'reviewed_at',
        'published_at',
    ];

    protected $hidden = ['config_snapshot'];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'passed' => 'boolean',
            'submitted_at' => 'datetime',
            'attempt_number' => 'integer',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'config_snapshot' => 'array',
            'earned_marks' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AttemptAnswer::class, 'attempt_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizAttemptQuestion::class, 'attempt_id')->orderBy('order');
    }

    public function gradingIsStale(): bool
    {
        $cutoff = now()->subMinutes(5);

        return $this->updated_at->lte($cutoff)
            && ! $this->questions()->where('updated_at', '>', $cutoff)->exists();
    }

    // Traditional quizzes predate publication. AI attempts must be explicitly released.
    public function scopeReleased(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->where(fn ($released) => $released->where('status', 'completed')->where('published_at', '<=', now()))
            ->orWhereHas('quiz', fn ($quiz) => $quiz->where('is_ai_generated', false)));
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
