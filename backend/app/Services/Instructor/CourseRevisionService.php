<?php

namespace App\Services\Instructor;

use App\Models\Course;
use App\Models\CourseVersion;
use App\Models\User;
use App\Services\ImageService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CourseRevisionService
{
    public function assertAvailable(): void
    {
        abort_unless(Schema::hasTable('course_versions') && Schema::hasColumn('courses', 'active_version_id'), 503, 'Course revisions are unavailable until the version migration is applied.');
    }

    public function canonical(Course $course): Course
    {
        if (! $this->available()) {
            return $course;
        }

        return $course->canonical_course_id
            ? Course::query()->findOrFail($course->canonical_course_id)
            : $course;
    }

    public function readVersion(Course $canonical): ?CourseVersion
    {
        if (! $this->available()) {
            return null;
        }
        if ($canonical->status === 'draft' && ! $canonical->canonical_course_id) {
            return null;
        }

        return CourseVersion::query()->where('course_id', $canonical->id)
            ->whereIn('status', ['draft', 'pending', 'rejected'])
            ->orderByDesc('version_number')->first()
            ?? $canonical->activeVersion;
    }

    public function readWorkspace(Course $canonical): Course
    {
        if (! $this->available()) {
            return $canonical;
        }
        $canonical = $this->canonical($canonical);
        if ($canonical->status === 'draft') {
            return $canonical;
        }

        $version = $this->readVersion($canonical);

        return $version?->versionCourse ?? $canonical;
    }

    public function editableWorkspace(Course $canonical, User $user): Course
    {
        if (! $this->available()) {
            abort_unless($canonical->instructor_id === $user->id, 404);
            abort_if($canonical->status !== 'draft', 503, 'Published course revisions are unavailable until the course version migration is applied.');
            return $canonical;
        }
        $canonical = $this->canonical($canonical);
        abort_unless($canonical->instructor_id === $user->id, 404);
        if ($canonical->status === 'draft') {
            abort_if($canonical->canonical_course_id !== null, 409, 'Revision copies must be edited through their published course.');
            return $canonical;
        }

        $version = CourseVersion::query()->where('course_id', $canonical->id)
            ->whereIn('status', ['draft', 'rejected'])
            ->orderByDesc('version_number')->first();
        if ($version) {
            return $version->versionCourse()->firstOrFail();
        }

        $pending = CourseVersion::query()->where('course_id', $canonical->id)->where('status', 'pending')->exists();
        abort_if($pending, 409, 'This revision is awaiting review and cannot be changed.');
        abort(409, 'Create a revision before editing a published course.');
    }

    public function begin(Course $course, User $author): CourseVersion
    {
        $this->assertAvailable();
        $canonical = $this->canonical($course);
        abort_unless($canonical->instructor_id === $author->id, 404);

        if ($canonical->status !== 'published') {
            abort(409, 'Only a published course can create a revision.');
        }

        $copiedStorageKeys = [];
        try {
            return DB::transaction(function () use ($canonical, $author, &$copiedStorageKeys) {
                $lockedCanonical = Course::query()->lockForUpdate()->findOrFail($canonical->id);
                abort_unless($lockedCanonical->instructor_id === $author->id, 404);
                abort_if($lockedCanonical->status !== 'published', 409, 'Only a published course can create a revision.');

                $latest = CourseVersion::query()->where('course_id', $lockedCanonical->id)->orderByDesc('version_number')->lockForUpdate()->first();
                if ($latest && $latest->status === 'pending') {
                    abort(409, 'A revision is already awaiting review.');
                }
                if ($latest && in_array($latest->status, ['draft', 'rejected'], true)) {
                    if ($latest->status === 'rejected') {
                        $latest->update(['status' => 'draft', 'rejection_reason' => null]);
                    }
                    return $latest->load('versionCourse');
                }

                $active = $lockedCanonical->activeVersion()->with('versionCourse')->first();
                $source = $active?->versionCourse ?? $lockedCanonical;
                $workspace = $source->replicate();
                $workspace->canonical_course_id = $lockedCanonical->id;
                $workspace->active_version_id = null;
                $workspace->status = 'draft';
                $workspace->save();
                app(ImageService::class)->copyForOwner($source, $workspace);

                $sectionMap = [];
                $lessonMap = [];
                foreach ($source->sections()->with(['lessons' => fn ($query) => $query->orderBy('order')])->orderBy('order')->get() as $section) {
                    $sectionCopy = $section->replicate();
                    $sectionCopy->course_id = $workspace->id;
                    $sectionCopy->save();
                    $sectionMap[$section->id] = $sectionCopy->id;

                    foreach ($section->lessons as $lesson) {
                        $lessonCopy = $lesson->replicate();
                        $lessonCopy->section_id = $sectionCopy->id;
                        $lessonCopy->save();
                        $lessonMap[$lesson->id] = $lessonCopy->id;
                    }
                }

                $this->cloneProjects($source, $workspace, $sectionMap, $lessonMap);
                $this->cloneResources($source, $workspace, $sectionMap, $lessonMap, $copiedStorageKeys);
                $this->cloneQuizzes($source, $workspace, $sectionMap, $lessonMap);

                $version = CourseVersion::query()->create([
                    'course_id' => $lockedCanonical->id,
                    'version_course_id' => $workspace->id,
                    'version_number' => ((int) $lockedCanonical->versions()->max('version_number')) + 1,
                    'status' => 'draft',
                    'author_id' => $author->id,
                    'parent_version_id' => $active?->id,
                ]);

                return $version->setRelation('versionCourse', $workspace);
            });
        } catch (Throwable $exception) {
            foreach ($copiedStorageKeys as $key) {
                Storage::disk('course_materials')->delete($key);
            }
            throw $exception;
        }
    }

    public function present(Course $canonical, Course $workspace): array
    {
        if (! $this->available()) {
            $data = $workspace->toArray();
            $data['id'] = $canonical->id;
            $data['can_edit'] = $canonical->status === 'draft';
            $data['revision_version'] = null;
            $data['revision_status'] = null;
            return $data;
        }
        $canonical = $this->canonical($canonical);
        $version = $workspace->canonical_course_id
            ? CourseVersion::query()->where('version_course_id', $workspace->id)->first()
            : null;
        $data = $workspace->toArray();
        $data['id'] = $canonical->id;
        $data['status'] = $canonical->status;
        $data['canonical_course_id'] = null;
        $data['revision_version'] = $version?->version_number;
        $data['revision_status'] = $version?->status;
        $data['can_edit'] = $canonical->status === 'draft'
            || in_array($version?->status, ['draft', 'rejected'], true);
        $data['active_version_number'] = $canonical->activeVersion?->version_number;

        return $data;
    }

    private function available(): bool
    {
        return Schema::hasTable('course_versions') && Schema::hasColumn('courses', 'active_version_id')
            && Schema::hasColumn('courses', 'canonical_course_id');
    }

    private function cloneProjects(Course $source, Course $workspace, array $sectionMap, array $lessonMap): void
    {
        if (! Schema::hasTable('coding_projects')) {
            return;
        }

        foreach (DB::table('coding_projects')->where('course_id', $source->id)->orderBy('id')->get() as $project) {
            $attributes = (array) $project;
            unset($attributes['id']);
            $attributes['course_id'] = $workspace->id;
                    abort_if($project->section_id && ! isset($sectionMap[$project->section_id]), 409, 'A coding project points outside the published course sections.');
                    abort_if($project->lesson_id && ! isset($lessonMap[$project->lesson_id]), 409, 'A coding project points outside the published course lessons.');
                    $attributes['section_id'] = $project->section_id ? $sectionMap[$project->section_id] : null;
                    $attributes['lesson_id'] = $project->lesson_id ? $lessonMap[$project->lesson_id] : null;
            $attributes['created_at'] = now();
            $attributes['updated_at'] = now();
            DB::table('coding_projects')->insert($attributes);
        }
    }

    private function cloneResources(Course $source, Course $workspace, array $sectionMap, array $lessonMap, array &$copiedStorageKeys): void
    {
        if (! Schema::hasTable('course_resources')) {
            return;
        }

        foreach (DB::table('course_resources')->where('course_id', $source->id)->orderBy('id')->get() as $resource) {
            $attributes = (array) $resource;
            unset($attributes['id']);
            $attributes['course_id'] = $workspace->id;
            abort_if($resource->section_id && ! isset($sectionMap[$resource->section_id]), 409, 'A learning resource points outside the published course sections.');
            abort_if($resource->lesson_id && ! isset($lessonMap[$resource->lesson_id]), 409, 'A learning resource points outside the published course lessons.');
            $attributes['section_id'] = $resource->section_id ? $sectionMap[$resource->section_id] : null;
            $attributes['lesson_id'] = $resource->lesson_id ? $lessonMap[$resource->lesson_id] : null;
            if ($resource->storage_key) {
                $disk = Storage::disk('course_materials');
                abort_unless($disk->exists($resource->storage_key), 409, 'A published course resource is missing from private storage; this revision was not created.');
                $newKey = (string) Str::uuid();
                if (! $disk->copy($resource->storage_key, $newKey)) {
                    throw new RuntimeException('A private resource could not be copied into the new course revision.');
                }
                $copiedStorageKeys[] = $newKey;
                $attributes['storage_key'] = $newKey;
            }
            $attributes['created_at'] = now();
            $attributes['updated_at'] = now();
            DB::table('course_resources')->insert($attributes);
        }
    }

    private function cloneQuizzes(Course $source, Course $workspace, array $sectionMap, array $lessonMap): void
    {
        if (! Schema::hasTable('quizzes')) {
            return;
        }

        $targets = [
            ['type' => 'course', 'old' => $source->id, 'new' => $workspace->id],
        ];
        foreach ($sectionMap as $oldId => $newId) {
            $targets[] = ['type' => 'section', 'old' => $oldId, 'new' => $newId];
        }
        foreach ($lessonMap as $oldId => $newId) {
            $targets[] = ['type' => 'lesson', 'old' => $oldId, 'new' => $newId];
        }

        foreach ($targets as $target) {
            foreach (DB::table('quizzes')->where('quizzable_type', $target['type'])->where('quizzable_id', $target['old'])->orderBy('id')->get() as $quiz) {
                $quizAttributes = (array) $quiz;
                unset($quizAttributes['id']);
                $quizAttributes['quizzable_id'] = $target['new'];
                $quizAttributes['created_at'] = now();
                $quizAttributes['updated_at'] = now();
                $newQuizId = DB::table('quizzes')->insertGetId($quizAttributes);

                foreach (DB::table('questions')->where('quiz_id', $quiz->id)->orderBy('id')->get() as $question) {
                    $questionAttributes = (array) $question;
                    unset($questionAttributes['id']);
                    $questionAttributes['quiz_id'] = $newQuizId;
                    $questionAttributes['created_at'] = now();
                    $questionAttributes['updated_at'] = now();
                    $newQuestionId = DB::table('questions')->insertGetId($questionAttributes);

                    foreach (DB::table('options')->where('question_id', $question->id)->orderBy('id')->get() as $option) {
                        $optionAttributes = (array) $option;
                        unset($optionAttributes['id']);
                        $optionAttributes['question_id'] = $newQuestionId;
                        $optionAttributes['created_at'] = now();
                        $optionAttributes['updated_at'] = now();
                        DB::table('options')->insert($optionAttributes);
                    }
                }
            }
        }
    }
}
