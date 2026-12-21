<?php

namespace App\Services\Instructor;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AIQuizService
{
    private const SOURCES = [
        'course' => Course::class,
        'section' => Section::class,
        'lesson' => Lesson::class,
    ];

    // Scope both the current quiz and any replacement source to the authenticated owner.
    private function scopeSource(Builder $query, User $owner, ?int $courseId): void
    {
        $courses = fn (Builder $courses) => $courses->where('instructor_id', $owner->id)
            ->when($courseId, fn ($q) => $q->where(fn ($scope) => $scope
                ->whereKey($courseId)
                ->orWhere('canonical_course_id', $courseId)));

        match ($query->getModel()::class) {
            Course::class => $courses($query),
            Section::class => $query->whereHas('course', $courses),
            Lesson::class => $query->whereHas('section.course', $courses),
        };
    }

    public function owned(User $owner, ?int $courseId = null): Builder
    {
        return Quiz::query()->where('is_ai_generated', true)
            ->whereHasMorph('quizzable', array_values(self::SOURCES),
                fn (Builder $source) => $this->scopeSource($source, $owner, $courseId))
            ->withCount('attempts')
            ->with(['quizzable' => function (MorphTo $source) {
                $source->constrain([
                    Course::class => fn ($query) => $query->select('id', 'title', 'canonical_course_id'),
                    Section::class => fn ($query) => $query->select('id', 'title', 'course_id')
                        ->with('course:id,canonical_course_id'),
                    Lesson::class => fn ($query) => $query->select('id', 'title', 'section_id')
                        ->with('section:id,course_id,title', 'section.course:id,canonical_course_id'),
                ]);
            }]);
    }

    public function submittedAttempts(User $owner, int $quiz): HasMany
    {
        return $this->owned($owner)->findOrFail($quiz)->attempts()
            ->whereIn('status', ['submitted', 'expired', 'grading', 'pending_review', 'completed'])
            ->whereNotNull('config_snapshot')->whereNotNull('submitted_at');
    }

    public function save(User $owner, array $data, ?int $id = null): Quiz
    {
        return DB::transaction(function () use ($owner, $data, $id) {
            $quiz = $id === null ? new Quiz : $this->owned($owner)->lockForUpdate()->findOrFail($id);
            $courseIds = [];
            if ($quiz->exists) {
                $courseIds[] = $this->courseIdForSource($quiz->quizzable_type, (int) $quiz->quizzable_id);
            }
            $target = $this->editableWorkspaceTarget($owner, $data);
            $courseIds[] = $target['workspace']->id;
            $courseIds = array_values(array_unique($courseIds));
            sort($courseIds);
            foreach ($courseIds as $courseId) {
                $course = Course::query()->lockForUpdate()->findOrFail($courseId);
                abort_unless($course->instructor_id === $owner->id, 404);
                $this->assertQuizChangesAllowed($course, $owner);
            }

            unset($data['course_id'], $data['is_published']);

            foreach (['available_from', 'available_until'] as $field) {
                $data[$field] = isset($data[$field]) ? Carbon::parse($data[$field])->utc() : null;
            }
            $data['programming_language'] ??= null;
            $data['question_types'] = array_map('intval', $data['question_types']);
            $wasPublished = $quiz->exists && $quiz->is_published;
            $quiz->fill($data);
            $quiz->is_ai_generated = true;

            if ($quiz->exists && $quiz->isDirty(['quizzable_type', 'quizzable_id']) && $quiz->attempts()->exists()) {
                abort(409, 'A quiz with attempts cannot be moved to a different source.');
            }

            if ($quiz->isDirty(['quizzable_type', 'quizzable_id', 'difficulty', 'questions_count',
                'question_types', 'total_marks', 'programming_language'])) {
                $quiz->generation_blueprint = null;
                if ($wasPublished) {
                    // A changed assessment configuration invalidates its reviewed plan.
                    // Keep attempt history, but require a fresh plan review before access.
                    $quiz->is_published = false;
                }
            }

            if (! $quiz->exists) {
                $quiz->is_published = false;
            }

            $this->checkPublication($quiz);
            $quiz->save();

            return $this->owned($owner)->findOrFail($quiz->id);
        });
    }

    /**
     * Resolve a selected target only within the course tree currently used by students.
     * The optional canonical course_id lets the server detect stale section/lesson ids from a
     * different course instead of silently accepting another valid course owned by the instructor.
     *
     * @return array{source: Course|Section|Lesson, workspace: Course}
     */
    private function editableWorkspaceTarget(User $owner, array $data): array
    {
        $type = $data['quizzable_type'];
        $sourceQuery = self::SOURCES[$type]::query();
        $this->scopeSource($sourceQuery, $owner, null);
        $source = $sourceQuery->lockForUpdate()->findOrFail((int) $data['quizzable_id']);

        $targetCourse = match ($type) {
            'course' => $source,
            'section' => $source->course()->lockForUpdate()->firstOrFail(),
            'lesson' => $source->section()->lockForUpdate()->firstOrFail()->course()->lockForUpdate()->firstOrFail(),
        };

        $revisions = app(CourseRevisionService::class);
        $targetCanonical = $revisions->canonical($targetCourse);
        $canonical = isset($data['course_id'])
            ? $owner->courses()->lockForUpdate()->findOrFail((int) $data['course_id'])
            : $targetCanonical;

        if ((int) $canonical->id !== (int) $targetCanonical->id) {
            throw ValidationException::withMessages([
                'quizzable_id' => 'The selected quiz source does not belong to the selected course.',
            ]);
        }

        $workspace = $revisions->quizWorkspace($canonical, $owner);
        if ($revisions->quizTargetIdInWorkspace($type, (int) $data['quizzable_id'], $workspace) === null) {
            throw ValidationException::withMessages([
                'quizzable_id' => 'The selected original target has no verified match in the active student course version.',
            ]);
        }

        return ['source' => $source, 'workspace' => $workspace];
    }

    public function publish(User $owner, int $id, bool $published, bool $blueprintReviewed = false): Quiz
    {
        return DB::transaction(function () use ($owner, $id, $published, $blueprintReviewed) {
            $quiz = $this->owned($owner)->lockForUpdate()->findOrFail($id);
            $course = Course::query()->lockForUpdate()->findOrFail($this->courseIdForSource($quiz->quizzable_type, (int) $quiz->quizzable_id));
            $this->assertQuizChangesAllowed($course, $owner);

            if ($published) {
                $canonical = app(CourseRevisionService::class)->canonical($course);
                $studentTree = app(CourseRevisionService::class)->quizWorkspace($canonical, $owner);
                $targetId = app(CourseRevisionService::class)->quizTargetIdInWorkspace(
                    $quiz->quizzable_type,
                    (int) $quiz->quizzable_id,
                    $studentTree,
                    allowLocalLegacy: true,
                );
                abort_if($targetId === null, 409,
                    'This quiz target has no verified match in the active student course version.');
            }

            if ($published && $quiz->is_ai_generated) {
                abort_unless($blueprintReviewed, 422, 'Review the current quiz blueprint before publishing.');
                $this->markBlueprintReviewed($quiz);
            }

            $quiz->is_published = $published;
            $this->checkPublication($quiz);
            $quiz->save();

            return $quiz;
        });
    }

    private function checkPublication(Quiz $quiz): void
    {
        if ($quiz->is_published && $quiz->available_until?->isPast()) {
            throw ValidationException::withMessages(['available_until' => 'The availability window has ended.']);
        }
    }

    public function delete(User $owner, int $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            $quiz = $this->owned($owner)->lockForUpdate()->findOrFail($id);
            $course = Course::query()->lockForUpdate()->findOrFail($this->courseIdForSource($quiz->quizzable_type, (int) $quiz->quizzable_id));
            $this->assertQuizChangesAllowed($course, $owner);
            abort_if($quiz->attempts()->exists(), 409, 'This quiz has attempts. Unpublish it instead.');
            $quiz->delete();
        });
    }

    private function assertQuizChangesAllowed(Course $course, User $owner): void
    {
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        abort_unless($canonical->instructor_id === $owner->id, 404);
        abort_if($canonical->status === 'archived', 409, 'Archived courses cannot be changed.');

        // Quizzes are independently managed assessments, not curriculum revisions.
        // The course must still pass its own approval workflow before students enroll,
        // but an in-flight course submission must not block quiz authoring/publication.
    }

    private function markBlueprintReviewed(Quiz $quiz): void
    {
        $plan = $quiz->generation_blueprint;
        $extract = app(QuizContentExtractor::class)->extract($quiz);
        $config = $quiz->only(['quizzable_type', 'quizzable_id', 'difficulty', 'programming_language',
            'questions_count', 'question_types', 'total_marks']);
        $fingerprint = hash('sha256', json_encode([$config, $extract['lessons']], JSON_THROW_ON_ERROR));
        $valid = $extract['summary']['ready']
            && is_array($plan)
            && ($plan['version'] ?? null) === 1
            && ($plan['fingerprint'] ?? null) === $fingerprint
            && is_array($plan['slots'] ?? null)
            && count($plan['slots']) === $quiz->questions_count;
        abort_unless($valid, 422, 'Generate or update the blueprint before publishing this quiz.');

        $plan['reviewed_at'] = now()->toISOString();
        $quiz->generation_blueprint = $plan;
    }

    private function courseIdForSource(string $type, int $id): int
    {
        return match ($type) {
            'course' => $id,
            'section' => (int) Section::query()->whereKey($id)->value('course_id'),
            'lesson' => (int) DB::table('lessons')->join('sections', 'sections.id', '=', 'lessons.section_id')
                ->where('lessons.id', $id)->value('sections.course_id'),
            default => 0,
        };
    }
}
