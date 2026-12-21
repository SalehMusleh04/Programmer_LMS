<?php

namespace App\Services\Instructor;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\Section;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class QuizContentExtractor
{
    private const MAX_CHARACTERS = 50000;

    public function extract(Quiz $quiz): array
    {
        $source = $quiz->quizzable;
        $targetCourse = match (true) {
            $source instanceof Course => $source,
            $source instanceof Section => $source->course,
            $source instanceof Lesson => $source->section?->course,
            default => null,
        };
        if (! $targetCourse) return $this->unavailable('The quiz target is no longer available.');

        $revisions = app(CourseRevisionService::class);
        // Morph eager-load scopes may select only display columns; reload the
        // canonical row so instructor ownership is available for workspace checks.
        $canonical = Course::query()->findOrFail($revisions->canonical($targetCourse)->id);
        $owner = $canonical->instructor;
        if (! $owner || $canonical->status === 'archived') {
            return $this->unavailable('The quiz target is no longer part of an active course.');
        }
        $workspace = $revisions->quizWorkspace($canonical, $owner);
        $localTargetId = $revisions->quizTargetIdInWorkspace(
            $quiz->quizzable_type,
            (int) $quiz->quizzable_id,
            $workspace,
            allowLocalLegacy: true,
        );
        if ($localTargetId === null) {
            return $this->unavailable('This original target has no verified match in the active student course version.');
        }

        $query = Lesson::query()->join('sections', 'sections.id', '=', 'lessons.section_id')
            ->select(['lessons.id', 'lessons.title', 'lessons.content', 'sections.course_id'])
            ->orderBy('sections.order')->orderBy('sections.id')
            ->orderBy('lessons.order')->orderBy('lessons.id');
        if (Schema::hasColumn('lessons', 'original_lesson_id')) {
            $query->addSelect('lessons.original_lesson_id');
        }

        $column = match ($quiz->quizzable_type) {
            (new Course)->getMorphClass() => 'sections.course_id',
            (new Section)->getMorphClass() => 'sections.id',
            (new Lesson)->getMorphClass() => 'lessons.id',
            default => null,
        };
        if (! $column) return $this->unavailable('This quiz target type is unsupported.');

        $lessons = [];
        $missing = 0;
        $characters = 0;
        foreach ($query->where($column, $localTargetId)->cursor() as $lesson) {
            $originalLessonId = $lesson->original_lesson_id
                ? (int) $lesson->original_lesson_id
                : ((int) $workspace->id === (int) $canonical->id
                    || $quiz->quizzable_type !== (new Course)->getMorphClass() ? (int) $lesson->id : null);
            // Never include an unmapped lesson from a legacy copied tree in AI context.
            if ($originalLessonId === null) continue;

            $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $lesson->content));
            if ($text === '') {
                $missing++;
                continue;
            }

            $characters += mb_strlen($text) + mb_strlen($lesson->title);
            if ($characters <= self::MAX_CHARACTERS) {
                $lessons[] = ['id' => $originalLessonId, 'title' => $lesson->title, 'text' => $text];
            }
        }

        $issue = match (true) {
            $characters > self::MAX_CHARACTERS => 'Select a smaller source. The limit is 50,000 characters.',
            ! $lessons => 'Add lesson text or a transcript to the mapped active-version lesson before generating a blueprint.',
            default => null,
        };

        return [
            'lessons' => $issue ? [] : $lessons,
            'summary' => [
                'ready' => $issue === null,
                'issue' => $issue,
                'included_lessons' => $issue ? 0 : count($lessons),
                'lessons_without_text' => $missing,
                'characters' => $characters,
            ],
        ];
    }

    private function unavailable(string $message): array
    {
        return ['lessons' => [], 'summary' => [
            'ready' => false, 'issue' => $message, 'included_lessons' => 0,
            'lessons_without_text' => 0, 'characters' => 0,
        ]];
    }
}
