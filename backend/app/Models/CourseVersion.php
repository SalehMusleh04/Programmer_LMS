<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseVersion extends Model
{
    protected $fillable = [
        'course_id',
        'version_course_id',
        'version_number',
        'status',
        'author_id',
        'parent_version_id',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'activated_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function versionCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'version_course_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_version_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class, 'course_version_id');
    }
}
