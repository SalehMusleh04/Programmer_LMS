<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Course extends Model
{
    protected $table = 'courses';

    protected $fillable = [
        'instructor_id',
        'canonical_course_id',
        'active_version_id',
        'category_id',
        'title',
        'description',
        'thumbnail',
        'price',
        'level',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
        ];
    }

    public function isPaid(): bool // paid = price > 0 (no is_premium column)
    {
        return $this->price > 0;
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('order');
    }

    public function lessons(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(Lesson::class, Section::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function students(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'enrollments')
            ->withPivot(['progress_percent', 'enrolled_at', 'completed_at'])
            ->withTimestamps();
    }

    public function quizzes(): MorphMany
    {
        return $this->morphMany(Quiz::class, 'quizzable');
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function thumbnail(): MorphOne
    {
        return $this->morphOne(Image::class, 'imageable')->where('role', 'thumbnail');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(CourseVersion::class, 'course_id')->orderBy('version_number');
    }

    public function activeVersion(): BelongsTo
    {
        return $this->belongsTo(CourseVersion::class, 'active_version_id');
    }

    public function canonicalCourse(): BelongsTo
    {
        return $this->belongsTo(self::class, 'canonical_course_id');
    }

    public function scopeCanonical($query)
    {
        return $query->whereNull('canonical_course_id');
    }

    public function latestSubmission(): HasOne
    {
        return $this->hasOne(CourseSubmission::class)->latestOfMany('revision_number');
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    public function aiRecommendations(): HasMany
    {
        return $this->hasMany(AiRecommendation::class);
    }

    public function codingProjects(): HasMany { return $this->hasMany(CodingProject::class); }
}
