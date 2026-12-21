<?php

namespace App\Services\Instructor;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualQuizService
{
    private const SOURCES = ['course' => Course::class, 'section' => Section::class, 'lesson' => Lesson::class];

    private function owned(User $owner): Builder
    {
        return Quiz::query()->where('is_ai_generated', false)
            ->whereHasMorph('quizzable', array_values(self::SOURCES), function (Builder $query, string $type) use ($owner) {
                match ($type) {
                    Course::class => $query->where('instructor_id', $owner->id),
                    Section::class => $query->whereHas('course', fn (Builder $course) => $course->where('instructor_id', $owner->id)),
                    Lesson::class => $query->whereHas('section.course', fn (Builder $course) => $course->where('instructor_id', $owner->id)),
                };
            })
            ->withCount('attempts')
            ->with(['quizzable' => function (MorphTo $source) {
                $source->constrain([
                    Course::class => fn ($query) => $query->select('id', 'title', 'canonical_course_id'),
                    Section::class => fn ($query) => $query->select('id', 'title', 'course_id')->with('course:id,title,canonical_course_id'),
                    Lesson::class => fn ($query) => $query->select('id', 'title', 'section_id')->with('section:id,title,course_id', 'section.course:id,title,canonical_course_id'),
                ]);
            }, 'questions.options']);
    }

    public function index(User $owner)
    {
        return $this->owned($owner)->latest('id')->paginate(12);
    }

    public function show(User $owner, int $id): Quiz
    {
        return $this->owned($owner)->findOrFail($id);
    }

    public function save(User $owner, array $data, ?int $id = null): Quiz
    {
        return DB::transaction(function () use ($owner, $data, $id) {
            $quiz = $id ? $this->owned($owner)->lockForUpdate()->findOrFail($id) : new Quiz;
            abort_if($quiz->exists && $quiz->attempts()->exists(), 409,
                'This quiz has student attempts, so its questions and settings are locked to preserve their results.');

            $target = $this->target($owner, $data);
            $canonical = app(CourseRevisionService::class)->canonical($target['course']);
            $locked = Course::query()->lockForUpdate()->findOrFail($canonical->id);
            abort_unless($locked->instructor_id === $owner->id, 404);
            abort_if($locked->status === 'archived', 409, 'Archived courses cannot receive quizzes.');

            $questions = $data['questions'];
            if (isset($data['available_until']) && Carbon::parse($data['available_until'])->isPast()) {
                throw ValidationException::withMessages(['available_until' => 'The closing time must be in the future.']);
            }
            $types = array_count_values(array_column($questions, 'type'));
            $isPublished = $quiz->exists ? $quiz->is_published : true;
            $quiz->fill([
                'quizzable_type' => $target['source']->getMorphClass(),
                'quizzable_id' => $target['source']->getKey(),
                'title' => $data['title'],
                'is_ai_generated' => false,
                'is_published' => $isPublished,
                'difficulty' => $data['difficulty'],
                'questions_count' => count($questions),
                'question_types' => $types,
                'total_marks' => $data['total_marks'],
                'duration_minutes' => $data['duration_minutes'],
                'max_attempts' => $data['max_attempts'],
                'pass_score' => $data['pass_score'],
                'available_from' => isset($data['available_from']) ? Carbon::parse($data['available_from'])->utc() : null,
                'available_until' => isset($data['available_until']) ? Carbon::parse($data['available_until'])->utc() : null,
                'requires_review' => false,
                'programming_language' => null,
                'generation_blueprint' => null,
            ]);
            $quiz->save();
            $quiz->questions()->delete();

            foreach ($questions as $row) {
                $question = $quiz->questions()->create([
                    'question_text' => $row['question_text'],
                    'type' => $row['type'],
                    'explanation' => $row['explanation'] ?? null,
                ]);
                foreach ($row['options'] as $index => $option) {
                    $question->options()->create([
                        'option_text' => $option['option_text'],
                        'is_correct' => $index === (int) $row['correct_option'],
                    ]);
                }
            }

            return $this->show($owner, $quiz->id);
        });
    }

    public function publish(User $owner, int $id, bool $published): Quiz
    {
        return DB::transaction(function () use ($owner, $id, $published) {
            $quiz = $this->owned($owner)->lockForUpdate()->findOrFail($id);
            abort_if($published && ! $quiz->questions()->exists(), 422, 'Add at least one question before publishing.');
            if ($published && $quiz->available_until?->isPast()) {
                throw ValidationException::withMessages(['available_until' => 'The closing time has already passed.']);
            }
            $quiz->is_published = $published;
            $quiz->save();

            return $this->show($owner, $id);
        });
    }

    public function delete(User $owner, int $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            $quiz = $this->owned($owner)->lockForUpdate()->findOrFail($id);
            abort_if($quiz->attempts()->exists(), 409, 'This quiz has attempts and cannot be deleted.');
            $quiz->delete();
        });
    }

    private function target(User $owner, array $data): array
    {
        $type = $data['quizzable_type'];
        $query = self::SOURCES[$type]::query();
        $source = match ($type) {
            'course' => $query->where('instructor_id', $owner->id)->lockForUpdate()->findOrFail($data['quizzable_id']),
            'section' => $query->whereHas('course', fn (Builder $course) => $course->where('instructor_id', $owner->id))
                ->lockForUpdate()->findOrFail($data['quizzable_id']),
            'lesson' => $query->whereHas('section.course', fn (Builder $course) => $course->where('instructor_id', $owner->id))
                ->lockForUpdate()->findOrFail($data['quizzable_id']),
        };
        $course = match ($type) {
            'course' => $source,
            'section' => $source->course()->lockForUpdate()->firstOrFail(),
            'lesson' => $source->section()->lockForUpdate()->firstOrFail()->course()->lockForUpdate()->firstOrFail(),
        };
        $revisions = app(CourseRevisionService::class);
        $canonical = $revisions->canonical($course);
        $selected = $owner->courses()->lockForUpdate()->findOrFail($data['course_id']);
        if ((int) $revisions->canonical($selected)->id !== (int) $canonical->id) {
            throw ValidationException::withMessages(['quizzable_id' => 'The selected quiz source is not part of this course.']);
        }
        $workspace = $revisions->quizWorkspace($canonical, $owner);
        if ($revisions->quizTargetIdInWorkspace($type, (int) $data['quizzable_id'], $workspace) === null) {
            throw ValidationException::withMessages(['quizzable_id' => 'The selected original target has no verified match in the active student course version.']);
        }

        return compact('source', 'course');
    }
}
