<?php

namespace App\Services\Instructor;

use App\Models\Lesson;
use App\Models\Quiz;

class QuizContentExtractor
{
    private const MAX_CHARACTERS = 50000;

    public function extract(Quiz $quiz): array
    {
        $query = Lesson::query()->join('sections', 'sections.id', '=', 'lessons.section_id')
            ->select(['lessons.id', 'lessons.title', 'lessons.content'])
            ->orderBy('sections.order')->orderBy('sections.id')
            ->orderBy('lessons.order')->orderBy('lessons.id');

        $column = match ($quiz->quizzable_type) {
            'lesson' => 'lessons.id',
            'section' => 'sections.id',
            'course' => 'sections.course_id',
        };

        $lessons = [];
        $missing = 0;
        $characters = 0;
        foreach ($query->where($column, $quiz->quizzable_id)->cursor() as $lesson) {
            // Preserve code, indentation and tags in programming examples. Never fetch video URLs.
            $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $lesson->content));
            if ($text === '') {
                $missing++;

                continue;
            }

            $characters += mb_strlen($text) + mb_strlen($lesson->title);
            if ($characters <= self::MAX_CHARACTERS) {
                $lessons[] = ['id' => $lesson->id, 'title' => $lesson->title, 'text' => $text];
            }
        }

        $issue = match (true) {
            $characters > self::MAX_CHARACTERS => 'Select a smaller source. The limit is 50,000 characters.',
            ! $lessons => 'Add lesson text or a transcript before generating a blueprint.',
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
}
