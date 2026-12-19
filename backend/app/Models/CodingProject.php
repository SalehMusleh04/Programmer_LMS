<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodingProject extends Model
{
    protected $fillable = ['course_id', 'section_id', 'lesson_id', 'title', 'description', 'instructions', 'requirements', 'deliverables', 'difficulty', 'estimated_minutes', 'starter_repository_url', 'reference_urls'];
    protected function casts(): array
    {
        return ['estimated_minutes' => 'integer', 'reference_urls' => 'array'];
    }
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}