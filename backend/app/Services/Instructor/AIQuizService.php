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
                app(CourseSubmissionGuard::class)->assertEditable($course);
            }

            unset($data['course_id']);

            foreach (['available_from', 'available_until'] as $field) {
                $data[$field] = isset($data[$field]) ? Carbon::parse($data[$field])->utc() : null;
            }
            $data['programming_language'] ??= null;
            $data['question_types'] = array_map('intval', $data['question_types']);
            $quiz->fill($data);
            $quiz->is_ai_generated = true;

            if ($quiz->exists && $quiz->isDirty(['quizzable_type', 'quizzable_id']) && $quiz->attempts()->exists()) {
                abort(409, 'A quiz with attempts cannot be moved to a different source.');
            }

            if ($quiz->isDirty(['quizzable_type', 'quizzable_id', 'difficulty', 'questions_count',
                'question_types', 'total_marks', 'programming_language'])) {
                $quiz->generation_blueprint = null;
            }

            $this->checkPublication($quiz);
            $quiz->save();

            return $this->owned($owner)->findOrFail($quiz->id);
        });
    }

    /**
     * Resolve a selected target only within the instructor's current editable course workspace.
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

        $workspace = $revisions->editableWorkspace($canonical, $owner);
        if ((int) $targetCourse->id !== (int) $workspace->id) {
            throw ValidationException::withMessages([
                'quizzable_id' => 'Choose a course, section, or lesson from the current editable course version.',
            ]);
        }

        return ['source' => $source, 'workspace' => $workspace];
    }

    public function publish(User $owner, int $id, bool $published): Quiz
    {
        return DB::transaction(function () use ($owner, $id, $published) {
            $quiz = $this->owned($owner)->lockForUpdate()->findOrFail($id);
            $course = Course::query()->lockForUpdate()->findOrFail($this->courseIdForSource($quiz->quizzable_type, (int) $quiz->quizzable_id));
            app(CourseSubmissionGuard::class)->assertEditable($course);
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
            app(CourseSubmissionGuard::class)->assertEditable($course);
            abort_if($quiz->attempts()->exists(), 409, 'This quiz has attempts. Unpublish it instead.');
            $quiz->delete();
        });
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
