<?php

namespace App\Services\Instructor;

use App\Models\CodingProject;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Quiz;
use App\Models\Review;
use App\Models\Section;
use App\Models\Certificate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CurriculumDeletionGuard
{
    public function assertLessonCanBeDeleted(Lesson $lesson): void
    {
        abort_if(
            $lesson->quizzes()->lockForUpdate()->value('id') !== null,
            409,
            'This lesson has an attached quiz. Reassign or remove it through the authorized quiz workflow before deleting the lesson.',
        );

        abort_if(
            $lesson->progress()->lockForUpdate()->value('id') !== null,
            409,
            'This lesson has student learning history and cannot be deleted.',
        );

        if (Schema::hasTable('course_resources')) {
            abort_if(
                CourseResource::query()->where('lesson_id', $lesson->id)->lockForUpdate()->value('id') !== null,
                409,
                'This lesson has course resources. Move or remove them before deleting the lesson.',
            );
        }

        if (Schema::hasTable('coding_projects')) {
            abort_if(
                CodingProject::query()->where('lesson_id', $lesson->id)->lockForUpdate()->value('id') !== null,
                409,
                'This lesson is referenced by a coding project. Move or remove the project before deleting the lesson.',
            );
        }
    }

    public function assertSectionCanBeDeleted(Section $section): void
    {
        abort_if(
            $section->lessons()->exists(),
            409,
            'This section still contains lessons. Move or remove its lessons before deleting the section.',
        );

        abort_if(
            $section->quizzes()->lockForUpdate()->value('id') !== null,
            409,
            'This section has an attached quiz. Reassign or remove it through the authorized quiz workflow before deleting the section.',
        );

        if (Schema::hasTable('course_resources')) {
            abort_if(
                CourseResource::query()->where('section_id', $section->id)->lockForUpdate()->value('id') !== null,
                409,
                'This section has course resources. Move or remove them before deleting the section.',
            );
        }

        if (Schema::hasTable('coding_projects')) {
            abort_if(
                CodingProject::query()->where('section_id', $section->id)->lockForUpdate()->value('id') !== null,
                409,
                'This section is referenced by a coding project. Move or remove the project before deleting the section.',
            );
        }
    }

    /**
     * @param  Collection<int, int>  $sectionIds
     * @param  Collection<int, int>  $lessonIds
     */
    public function assertCourseCanBeDeleted(Course $course, Collection $sectionIds, Collection $lessonIds): void
    {
        abort_if($course->enrollments()->lockForUpdate()->value('id') !== null, 409, 'This course has enrollment history and cannot be deleted. Archive it to preserve lifetime access.');
        abort_if($course->payments()->lockForUpdate()->value('id') !== null, 409, 'This course has payment history and cannot be deleted.');
        abort_if($course->reviews()->withoutGlobalScope(Review::VISIBILITY_SCOPE)->lockForUpdate()->value('id') !== null, 409, 'This course has student reviews and cannot be deleted.');
        abort_if($course->aiRecommendations()->lockForUpdate()->value('id') !== null, 409, 'This course has student recommendation history and cannot be deleted.');

        if (Schema::hasTable('certificates')) {
            abort_if(
                Certificate::query()->where('course_id', $course->id)->lockForUpdate()->value('id') !== null,
                409,
                'This course has issued certificates and cannot be deleted.',
            );
        }

        $quizExists = Quiz::query()->where(function ($query) use ($course, $sectionIds, $lessonIds) {
            $query->where(function ($target) use ($course) {
                $target->where('quizzable_type', $course->getMorphClass())
                    ->where('quizzable_id', $course->id);
            });

            if ($sectionIds->isNotEmpty()) {
                $query->orWhere(function ($target) use ($sectionIds) {
                    $target->where('quizzable_type', (new Section)->getMorphClass())
                        ->whereIn('quizzable_id', $sectionIds);
                });
            }

            if ($lessonIds->isNotEmpty()) {
                $query->orWhere(function ($target) use ($lessonIds) {
                    $target->where('quizzable_type', (new Lesson)->getMorphClass())
                        ->whereIn('quizzable_id', $lessonIds);
                });
            }
        })->lockForUpdate()->value('id') !== null;

        abort_if(
            $quizExists,
            409,
            'This course curriculum has attached quizzes. Reassign or remove them through the authorized quiz workflow before deleting the course.',
        );

        if ($lessonIds->isNotEmpty()) {
            abort_if(
                LessonProgress::query()->whereIn('lesson_id', $lessonIds)->lockForUpdate()->value('id') !== null,
                409,
                'This course has student learning history and cannot be deleted. Archive it to preserve access.',
            );
        }

        if (Schema::hasTable('course_resources')) {
            abort_if(
                CourseResource::query()->where('course_id', $course->id)
                    ->orWhereIn('section_id', $sectionIds->isEmpty() ? [-1] : $sectionIds)
                    ->orWhereIn('lesson_id', $lessonIds->isEmpty() ? [-1] : $lessonIds)
                    ->lockForUpdate()->value('id') !== null,
                409,
                'This course has learning resources and cannot be deleted. Remove or reassign them first.',
            );
        }

        if (Schema::hasTable('coding_projects')) {
            abort_if(
                CodingProject::query()->where('course_id', $course->id)->lockForUpdate()->value('id') !== null,
                409,
                'This course has coding projects and cannot be deleted. Remove or reassign them first.',
            );
        }
    }
}
