<?php

namespace App\Models;

use Database\Factories\UserFactory;
use App\Http\Controllers\Api\HomeController;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    // role and status are NOT fillable on purpose: only the backend (admin / approval) changes them.
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'avatar',
        'bio',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // ---- avatar_url: full link to the photo, added to every JSON of the user (/me, /login ...) ----
    protected $appends = ['avatar_url'];

    public function getAvatarUrlAttribute(): ?string
    {
        return HomeController::fileUrl($this->avatar);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // ---- helpers ----
    public function isStudent(): bool { return $this->role === 'student'; }
    public function isInstructor(): bool { return $this->role === 'instructor'; }
    public function isAdmin(): bool { return $this->role === 'admin'; }

    // ---- relations ----
    public function instructorApplications(): HasMany
    {
        return $this->hasMany(InstructorApplication::class);
    }

    public function reviewedApplications(): HasMany
    {
        return $this->hasMany(InstructorApplication::class, 'reviewed_by');
    }

    public function courses(): HasMany // courses this user teaches
    {
        $courses = $this->hasMany(Course::class, 'instructor_id');

        return Schema::hasColumn('courses', 'canonical_course_id')
            ? $courses->whereNull('canonical_course_id')
            : $courses;
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function enrolledCourses()
    {
        return $this->belongsToMany(Course::class, 'enrollments')
            ->withPivot(['progress_percent', 'enrolled_at', 'completed_at'])
            ->withTimestamps();
    }

    public function lessonProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function writtenReviews(): HasMany // reviews this user wrote
    {
        return $this->hasMany(Review::class);
    }

    public function reviews(): MorphMany // reviews about this user (as instructor)
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function avatar(): MorphOne
    {
        return $this->morphOne(Image::class, 'imageable')->where('role', 'avatar');
    }

    public function aiRecommendations(): HasMany
    {
        return $this->hasMany(AiRecommendation::class);
    }
}
