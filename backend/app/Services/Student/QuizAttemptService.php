<?php

namespace App\Services\Student;

use App\Jobs\GenerateQuizQuestions;
use App\Jobs\GradeQuizAttempt;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Section;
use App\Models\User;
use App\Services\Instructor\CourseRevisionService;
use App\Services\Instructor\QuizBlueprintService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuizAttemptService
{
    public function __construct(private readonly QuizBlueprintService $blueprints) {}

    private function inCourse(int $course): Builder
    {
        $workspace = Course::query()->findOrFail($course);
        $revisions = app(CourseRevisionService::class);
        $courseIds = $revisions->quizTargetIdsInWorkspace('course', $workspace);
        $sectionIds = $revisions->quizTargetIdsInWorkspace('section', $workspace);
        $lessonIds = $revisions->quizTargetIdsInWorkspace('lesson', $workspace);

        return Quiz::whereHasMorph('quizzable', [Course::class, Section::class, Lesson::class],
            fn (Builder $source, string $type) => match ($type) {
                Course::class => $source->whereIn($source->getModel()->getQualifiedKeyName(), $courseIds),
                Section::class => $source->whereIn('id', $sectionIds),
                Lesson::class => $source->whereIn('id', $lessonIds),
            });
    }

    private function enrolledVersionCourseId(User $student, int $course): int
    {
        abort_unless($student->isStudent() && $student->status === 'active', 403);
        $enrollment = Enrollment::query()->with('courseVersion')
            ->where('user_id', $student->id)
            ->where('course_id', $course)
            ->whereHas('course', fn (Builder $query) => $query->where('status', 'published'))
            ->first();
        abort_unless($enrollment, 404);

        $version = $enrollment->courseVersion;
        if ($version) {
            abort_unless((int) $version->course_id === $course && $version->status === 'approved', 404);
            $versionCourse = $version->versionCourse;
            abort_unless($versionCourse && (! $versionCourse->canonical_course_id
                || (int) $versionCourse->canonical_course_id === $course), 404);
            return (int) $versionCourse->id;
        }

        // Quiz targets are cloned into the published course workspace. Students
        // enter through the canonical course URL, so resolve their purchased
        // version before looking up course/section/lesson polymorphic targets.
        $activeVersion = Course::query()->with('activeVersion')->findOrFail($course)->activeVersion;
        abort_if($activeVersion && $activeVersion->status !== 'approved', 404);
        $versionCourseId = $activeVersion?->version_course_id ?? $course;

        return (int) $versionCourseId;
    }

    private function visible(User $student, int $course): Builder
    {
        $versionCourseId = $this->enrolledVersionCourseId($student, $course);

        return $this->inCourse($versionCourseId)
            ->where('is_ai_generated', true)->where('is_published', true);
    }

    private function unlocked(User $student, int $course): bool
    {
        // Course-level exams follow the course player's three distinct preliminary passes.
        $versionCourseId = $this->enrolledVersionCourseId($student, $course);
        $preliminary = $this->inCourse($versionCourseId)->where('quizzable_type', '!=', 'course')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $ai) => $ai->where('is_ai_generated', true)->where('is_published', true))
                ->orWhere(fn (Builder $fixed) => $fixed->where('is_ai_generated', false)
                    ->where(fn (Builder $legacy) => $legacy->where('is_published', true)->orWhereNull('question_types'))))
            ->select('id');

        // Historical fixed quizzes predate published_at. AI results must have been released.
        return $student->quizAttempts()->whereIn('quiz_id', $preliminary)
            ->where('passed', true)
            ->released()
            ->distinct()->count('quiz_id') >= 3;
    }

    private function open(Quiz $quiz): bool
    {
        return (! $quiz->available_from || $quiz->available_from->lte(now()))
            && (! $quiz->available_until || $quiz->available_until->gt(now()));
    }

    public function status(QuizAttempt $attempt): string
    {
        return match (true) {
            $attempt->status === 'in_progress' && $attempt->expires_at?->lte(now()) => 'expired',
            $attempt->status === 'generating' && $attempt->updated_at->lte(now()->subMinutes(5)) => 'failed',
            default => $attempt->status,
        };
    }

    public function catalog(User $student, int $course): array
    {
        $quizzes = $this->visible($student, $course)->orderBy('id')->get();
        $unlocked = ! $quizzes->contains('quizzable_type', 'course') || $this->unlocked($student, $course);
        $history = $student->quizAttempts()->whereIn('quiz_id', $quizzes->modelKeys())
            ->orderByDesc('attempt_number')->get(['id', 'quiz_id', 'attempt_number', 'updated_at', 'expires_at', 'status'])
            ->groupBy('quiz_id');

        return $quizzes->map(function (Quiz $quiz) use ($history, $unlocked) {
            $attempts = $history->get($quiz->id, collect());
            $last = $attempts->first();
            $active = $last && in_array($this->status($last), ['generating', 'in_progress'], true);
            $used = $attempts->filter(fn ($a) => ! in_array($this->status($a), ['failed', 'generating'], true))->count();
            $reason = match (true) {
                ! $this->open($quiz) => 'outside_availability',
                $quiz->quizzable_type === 'course' && ! $unlocked => 'final_locked',
                $active => null,
                $used >= $quiz->max_attempts => 'attempt_limit',
                ! $quiz->generation_blueprint => 'missing_blueprint',
                default => null,
            };

            return $quiz->only(['id', 'title', 'quizzable_type', 'quizzable_id', 'difficulty',
                'questions_count', 'total_marks', 'duration_minutes', 'max_attempts', 'pass_score',
                'available_from', 'available_until', 'programming_language']) + [
                    'attempts_used' => $used,
                    'results' => $attempts->filter(fn ($a) => in_array($this->status($a),
                        ['submitted', 'grading', 'expired', 'pending_review', 'completed'], true))
                        ->map(fn ($a) => $a->only(['id', 'attempt_number']))->values(),
                    'active_attempt_id' => $active ? $last->id : null,
                    'locked_reason' => $reason,
                ];
        })->all();
    }

    private function authorizeStart(User $student, int $course, Quiz $quiz): void
    {
        abort_unless($this->open($quiz), 403, 'This quiz is outside its availability window.');
        abort_if($quiz->quizzable_type === 'course' && ! $this->unlocked($student, $course),
            403, 'Pass three quizzes to unlock the final exam.');
    }

    public function expireIfDue(int $attemptId): void
    {
        // A delayed worker must never replace a manual submission or extend the deadline.
        DB::transaction(function () use ($attemptId) {
            $closed = QuizAttempt::whereKey($attemptId)->where('status', 'in_progress')->whereNull('submitted_at')
                ->where('expires_at', '<=', now())->whereNotNull('config_snapshot')
                ->update(['status' => 'expired', 'submitted_at' => DB::raw('expires_at')]);
            if ($closed) {
                Bus::dispatch(new GradeQuizAttempt($attemptId));
            }
        });
    }

    public function find(User $student, int $course, int $quiz, int $id, bool $lock = false): QuizAttempt
    {
        // Multiple students can save concurrently. Only the student's attempt needs an exclusive lock.
        $current = $this->visible($student, $course)->when($lock, fn ($q) => $q->sharedLock())->findOrFail($quiz);
        $attempt = $student->quizAttempts()->where('quiz_id', $quiz)
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        if ($attempt->status === 'in_progress' && $this->status($attempt) === 'expired') {
            $this->expireIfDue($id);
            $attempt->refresh();
        }
        if (in_array($this->status($attempt), ['generating', 'in_progress'], true)) {
            $this->authorizeStart($student, $course, $current);
        }

        return $attempt;
    }

    private function settings(Quiz $quiz): array
    {
        return $quiz->only(['quizzable_type', 'quizzable_id', 'title', 'difficulty', 'question_types',
            'questions_count', 'total_marks', 'pass_score', 'programming_language', 'duration_minutes',
            'max_attempts', 'requires_review', 'generation_blueprint']) + [
                'available_from' => $quiz->available_from?->toISOString(),
                'available_until' => $quiz->available_until?->toISOString(),
            ];
    }

    public function start(User $student, int $course, int $id): QuizAttempt
    {
        return DB::transaction(function () use ($student, $course, $id) {
            // Serialize allocation, including the first attempt which has no row to lock yet.
            $quiz = $this->visible($student, $course)->lockForUpdate()->findOrFail($id);
            $this->authorizeStart($student, $course, $quiz);
            $last = $student->quizAttempts()->where('quiz_id', $id)
                ->orderByDesc('attempt_number')->lockForUpdate()->first();
            $status = $last ? $this->status($last) : null;
            if (in_array($status, ['generating', 'in_progress'], true)) {
                return $last;
            }

            $number = $status === 'failed' ? $last->attempt_number : ($last?->attempt_number ?? 0) + 1;
            abort_if($number > $quiz->max_attempts, 403, 'Maximum attempts reached.');
            $this->blueprints->lessonsForAttempt($quiz);

            if ($status === 'expired' && $last->status === 'in_progress') {
                $this->expireIfDue($last->id);
            }
            $attempt = $status === 'failed' ? $last : new QuizAttempt;
            if ($attempt->exists) {
                $attempt->questions()->delete();
            }
            $version = Str::uuid()->toString();
            $attempt->fill([
                'quiz_id' => $id, 'user_id' => $student->id, 'attempt_number' => $number,
                'status' => 'generating',
                'config_snapshot' => ['course_id' => $course, 'generation_id' => $version, 'settings' => $this->settings($quiz)],
            ])->save();

            // The project's database queue and attempt insert share the same transaction.
            Bus::dispatch(new GenerateQuizQuestions($attempt->id, $version, 0));

            return $attempt->refresh();
        });
    }

    public function generationLessons(QuizAttempt $attempt, Quiz $quiz): array
    {
        $snapshot = $attempt->config_snapshot;
        $student = $attempt->user;
        $course = $snapshot['course_id'];
        abort_unless($this->visible($student, $course)->whereKey($quiz->id)->exists(), 404);
        $this->authorizeStart($student, $course, $quiz);
        // MySQL may sort object keys when storing a nested JSON snapshot.
        abort_unless($this->status($attempt) === 'generating'
            && $snapshot['settings'] == $this->settings($quiz), 409);

        return $this->blueprints->lessonsForAttempt($quiz);
    }
}
