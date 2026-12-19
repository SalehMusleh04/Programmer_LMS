<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Schema;

class Review extends Model
{
    public const VISIBILITY_SCOPE = 'visible_reviews';

    protected static function booted(): void
    {
        static::addGlobalScope(self::VISIBILITY_SCOPE,
            function (Builder $query): void {
                if (Schema::hasColumn('reviews', 'is_hidden')) {
                    $query->where($query->qualifyColumn('is_hidden'), false);
                }
            });
    }

    protected $table = 'reviews';

    protected $fillable = [
        'user_id',
        'reviewable_type',
        'reviewable_id',
        'rating',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_hidden' => 'boolean',
            'moderation_data' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewable(): MorphTo // returns the Course or the instructor (User)
    {
        return $this->morphTo();
    }
}
