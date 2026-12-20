<?php

namespace App\Services\Instructor;

use App\Http\Requests\Instructor\CurriculumRequest;
use App\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CourseReadinessService
{
    public function evaluate(Course $course): array
    {
        $errors = [];
        $missing = [];
        $warnings = [];
        $checks = [];

        $check = function (string $key, string $label, bool $passed, ?string $message = null) use (&$checks, &$missing, &$errors): void {
            $checks[] = ['key' => $key, 'label' => $label, 'passed' => $passed, 'message' => $message];
            if (! $passed) {
                $missing[] = ['key' => $key, 'label' => $label, 'message' => $message];
                $errors[$key] = [$message ?? "{$label} is required."];
            }
        };

        $title = trim((string) $course->title);
        $check('title', 'Course title', mb_strlen($title) >= 3 && mb_strlen($title) <= 160, 'Enter a course title between 3 and 160 characters.');
        $check('description', 'Course description', filled(trim((string) $course->description)), 'Add a course description.');
        $check('category_id', 'Category', $course->category_id !== null && $course->category()->exists(), 'Choose an existing course category.');
        $check('level', 'Difficulty level', in_array($course->level, ['beginner', 'intermediate', 'advanced'], true), 'Choose a valid course level.');
        $check('price', 'One-time price', $this->validPrice($course->price), 'Enter a valid non-negative price with up to two decimal places.');

        $thumbnailImage = Schema::hasTable('images')
            ? $course->images()->where('role', 'thumbnail')->first()
            : null;
        $legacyThumbnail = trim((string) $course->thumbnail);
        $thumbnailPath = trim((string) ($thumbnailImage?->path ?? $legacyThumbnail));
        $thumbnailDisk = $thumbnailImage?->disk ?? 'public';
        $thumbnailExists = $thumbnailPath !== '' && \Illuminate\Support\Facades\Storage::disk($thumbnailDisk)->exists($thumbnailPath);
        if (! $thumbnailExists && $legacyThumbnail !== '' && $thumbnailPath !== $legacyThumbnail) {
            $thumbnailExists = \Illuminate\Support\Facades\Storage::disk('public')->exists($legacyThumbnail);
        }
        $check('thumbnail', 'Persisted course thumbnail', (bool) $thumbnailExists, 'Upload a JPG, PNG, or WebP course thumbnail before submitting for approval.');

        $sections = $course->sections()->with(['lessons' => fn ($query) => $query->orderBy('order')])->orderBy('order')->get();
        $check('sections', 'At least one section', $sections->isNotEmpty(), 'Add at least one curriculum section.');

        $lessons = $sections->flatMap(fn ($section) => $section->lessons);
        $validLessons = $lessons->filter(function ($lesson) use ($sections, $course): bool {
            $section = $sections->firstWhere('id', $lesson->section_id);
            if (! $section || (int) $section->course_id !== (int) $course->id) {
                return false;
            }

            if (trim((string) $lesson->title) === '') {
                return false;
            }

            if ($lesson->type === 'video') {
                return CurriculumRequest::youtubeId($lesson->video_url) !== null;
            }

            return $lesson->type === 'reading' && trim((string) $lesson->content) !== '';
        });

        $lessonMessage = $lessons->isEmpty()
            ? 'Add at least one lesson to your curriculum.'
            : 'Add a valid video lesson with a YouTube URL or a reading lesson with content.';
        $check('lessons', 'At least one valid lesson', $validLessons->isNotEmpty(), $lessonMessage);

        if ($lessons->count() !== $validLessons->count()) {
            $errors['curriculum'] = ['One or more lessons have invalid content or a broken section relationship.'];
            $checks[] = ['key' => 'curriculum', 'label' => 'Lesson content and relationships', 'passed' => false, 'message' => $errors['curriculum'][0]];
        } else {
            $checks[] = ['key' => 'curriculum', 'label' => 'Lesson content and relationships', 'passed' => true, 'message' => null];
        }

        if (! Schema::hasTable('coding_projects')) {
            $warnings[] = 'Coding Projects are unavailable until the project migration is applied; they are optional for submission.';
        }
        if (! Schema::hasTable('course_resources')) {
            $warnings[] = 'Course Resources are unavailable until the resources migration is applied; they are optional for submission.';
        }

        if (Schema::hasTable('coding_projects')) {
            $projects = DB::table('coding_projects')->where('course_id', $course->id)->get();
            $projectsValid = $projects->every(function ($project) use ($course): bool {
                if ($project->section_id && ! $course->sections()->whereKey($project->section_id)->exists()) return false;
                if ($project->lesson_id && ! $course->lessons()->where('lessons.id', $project->lesson_id)->exists()) return false;
                if ($project->lesson_id && $project->section_id && ! DB::table('lessons')->where('id', $project->lesson_id)->where('section_id', $project->section_id)->exists()) return false;
                return true;
            });
            $checks[] = ['key' => 'project_placements', 'label' => 'Coding project relationships', 'passed' => $projectsValid, 'message' => $projectsValid ? null : 'A coding project points to a section or lesson outside this course.'];
            if (! $projectsValid) $errors['project_placements'] = ['A coding project points to a section or lesson outside this course.'];
        }

        if (Schema::hasTable('course_resources')) {
            $resources = DB::table('course_resources')->where('course_id', $course->id)->get();
            $resourcePlacementsValid = $resources->every(function ($resource) use ($course): bool {
                if ($resource->section_id && ! $course->sections()->whereKey($resource->section_id)->exists()) return false;
                if ($resource->lesson_id && ! $course->lessons()->where('lessons.id', $resource->lesson_id)->exists()) return false;
                if ($resource->lesson_id && $resource->section_id && ! DB::table('lessons')->where('id', $resource->lesson_id)->where('section_id', $resource->section_id)->exists()) return false;
                return true;
            });
            $resourceFilesValid = $resources->every(function ($resource): bool {
                if (! $resource->filename) return true;

                return $resource->storage_key
                    && \Illuminate\Support\Facades\Storage::disk('course_materials')->exists($resource->storage_key);
            });
            $resourcesValid = $resourcePlacementsValid && $resourceFilesValid;
            $resourceMessage = ! $resourcePlacementsValid
                ? 'A learning resource points to a section or lesson outside this course.'
                : (! $resourceFilesValid ? 'A learning resource file is missing. Replace or remove it before submitting.' : null);
            $checks[] = ['key' => 'resource_placements', 'label' => 'Learning resource relationships and files', 'passed' => $resourcesValid, 'message' => $resourceMessage];
            if (! $resourcesValid) $errors['resource_placements'] = [$resourceMessage];
        }

        return [
            'ready' => $missing === [] && $errors === [],
            'checks' => $checks,
            'missing_requirements' => $missing,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    public function snapshot(Course $course): array
    {
        $course->load([
            'category:id,name',
            'sections' => fn ($query) => $query->orderBy('order')->with(['lessons' => fn ($lessons) => $lessons->orderBy('order')]),
        ]);

        $snapshot = [
            'course' => $course->only(['id', 'instructor_id', 'category_id', 'title', 'description', 'thumbnail', 'price', 'level']),
            'category' => $course->category?->only(['id', 'name']),
            'sections' => $course->sections->map(fn ($section) => [
                'id' => $section->id,
                'title' => $section->title,
                'order' => $section->order,
                'lessons' => $section->lessons->map(fn ($lesson) => $lesson->only(['id', 'title', 'type', 'video_url', 'content', 'duration', 'order']))->values()->all(),
            ])->values()->all(),
            'optional_content' => [],
        ];

        if (Schema::hasTable('coding_projects')) {
            $snapshot['optional_content']['coding_projects'] = DB::table('coding_projects')
                ->where('course_id', $course->id)
                ->orderBy('id')
                ->get()
                ->map(fn ($project) => (array) $project)
                ->all();
        }

        if (Schema::hasTable('course_resources')) {
            $snapshot['optional_content']['resources'] = DB::table('course_resources')
                ->where('course_id', $course->id)
                ->orderBy('id')
                ->get(['id', 'section_id', 'lesson_id', 'title', 'description', 'url', 'filename', 'bytes', 'created_at'])
                ->map(fn ($resource) => (array) $resource)
                ->all();
        }

        if (Schema::hasTable('quizzes')) {
            $targets = [['course', $course->id]];
            foreach ($course->sections as $section) {
                $targets[] = ['section', $section->id];
                foreach ($section->lessons as $lesson) {
                    $targets[] = ['lesson', $lesson->id];
                }
            }
            $snapshot['optional_content']['quizzes'] = collect($targets)->flatMap(function (array $target): array {
                return DB::table('quizzes')
                    ->where('quizzable_type', $target[0])
                    ->where('quizzable_id', $target[1])
                    ->orderBy('id')
                    ->get()
                    ->map(function ($quiz): array {
                        $data = (array) $quiz;
                        unset($data['generation_blueprint']);
                        $data['questions'] = DB::table('questions')->where('quiz_id', $quiz->id)->orderBy('id')->get()
                            ->map(fn ($question) => [
                                ...((array) $question),
                                'options' => DB::table('options')->where('question_id', $question->id)->orderBy('id')->get()->map(fn ($option) => (array) $option)->all(),
                            ])->all();
                        return $data;
                    })
                    ->all();
            })->values()->all();
        }

        return $snapshot;
    }

    private function validPrice(mixed $value): bool
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return false;
        }
        if (! preg_match('/^(\d{1,6})(?:\.(\d{1,2}))?$/', (string) $value, $parts)) {
            return false;
        }

        return (int) $parts[1] < 999999
            || ((int) $parts[1] === 999999 && (int) str_pad($parts[2] ?? '', 2, '0') <= 99);
    }
}
