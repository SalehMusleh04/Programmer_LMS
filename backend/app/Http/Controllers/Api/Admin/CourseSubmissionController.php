<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectCourseSubmissionRequest;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\CourseSubmission;
use App\Models\CourseVersion;
use App\Services\Instructor\CourseReadinessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CourseSubmissionController extends Controller
{
    public function index(Request $request)
    {
        $this->ensureSchema();
        $filters = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $submissions = CourseSubmission::query()
            ->select(['id', 'course_id', 'course_version_id', 'instructor_id', 'revision_number', 'status', 'snapshot_hash', 'submitted_at', 'reviewed_by', 'reviewed_at', 'rejection_reason'])
            ->with(['course:id,title,price,level,status,active_version_id', 'courseVersion:id,version_number,status', 'instructor:id,name'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return response()->json($submissions);
    }

    public function show(int $submission)
    {
        $this->ensureSchema();
        $submission = CourseSubmission::query()->findOrFail($submission);
        $submission->load(['course.category:id,name', 'course.activeVersion.versionCourse', 'courseVersion', 'instructor:id,name', 'reviewer:id,name']);
        $currentVersionCourse = $submission->course?->activeVersion?->versionCourse;

        return response()->json([
            'submission' => $submission->only(['id', 'course_id', 'course_version_id', 'instructor_id', 'revision_number', 'status', 'snapshot_hash', 'submitted_at', 'reviewed_at', 'rejection_reason']),
            'instructor' => $submission->instructor?->only(['id', 'name']),
            'reviewer' => $submission->reviewer?->only(['id', 'name']),
            'revision' => $submission->courseVersion?->only(['id', 'version_number', 'status', 'parent_version_id']),
            'snapshot' => $submission->snapshot,
            'current_version' => $currentVersionCourse ? app(CourseReadinessService::class)->snapshot($currentVersionCourse) : null,
            'resources' => $this->resourceReviewData($submission),
        ]);
    }

    public function approve(Request $request, int $submission)
    {
        $this->ensureSchema();
        $submission = CourseSubmission::query()->findOrFail($submission);
        $approved = DB::transaction(function () use ($request, $submission) {
            $lockedSubmission = CourseSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            $course = Course::query()->lockForUpdate()->findOrFail($lockedSubmission->course_id);
            abort_if($lockedSubmission->status !== 'pending', 409, 'This submission is no longer awaiting review.');
            abort_if($lockedSubmission->instructor_id === $request->user()->id, 403, 'Administrators cannot approve their own course.');

            $readiness = app(CourseReadinessService::class);
            if ($lockedSubmission->course_version_id) {
                $version = CourseVersion::query()->lockForUpdate()->findOrFail($lockedSubmission->course_version_id);
                abort_if($version->course_id !== $course->id || $version->status !== 'pending' || $course->status !== 'published', 409, 'This revision is no longer awaiting review.');
                $content = Course::query()->lockForUpdate()->findOrFail($version->version_course_id);
            } else {
                abort_if($course->status !== 'draft' || $course->active_version_id, 409, 'This course is no longer awaiting first publication.');
                $content = $course;
            }

            $currentSnapshot = $readiness->snapshot($content);
            $currentHash = hash('sha256', json_encode($currentSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            abort_unless(hash_equals($lockedSubmission->snapshot_hash, $currentHash), 409, 'The submitted content changed after review began. The revision was not activated.');
            abort_unless($readiness->evaluate($content)['ready'], 409, 'The submitted course is no longer ready for publication.');

            if ($lockedSubmission->course_version_id) {
                $course->update(collect($content->only(['title', 'description', 'category_id', 'thumbnail', 'price', 'level']))->all());
                $course->update(['active_version_id' => $version->id]);
                $version->update([
                    'status' => 'approved',
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'activated_at' => now(),
                    'rejection_reason' => null,
                ]);
            } else {
                $version = CourseVersion::query()->create([
                    'course_id' => $course->id,
                    'version_course_id' => $course->id,
                    'version_number' => ((int) $course->versions()->max('version_number')) + 1,
                    'status' => 'approved',
                    'author_id' => $lockedSubmission->instructor_id,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'activated_at' => now(),
                ]);
                $course->update(['status' => 'published', 'active_version_id' => $version->id]);
                $lockedSubmission->update(['course_version_id' => $version->id]);
            }

            $lockedSubmission->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            return $lockedSubmission->fresh();
        });

        return response()->json(['message' => 'Course version approved and activated.', 'submission' => $approved]);
    }

    public function reject(RejectCourseSubmissionRequest $request, int $submission)
    {
        $this->ensureSchema();
        $submission = CourseSubmission::query()->findOrFail($submission);
        $rejected = DB::transaction(function () use ($request, $submission) {
            $lockedSubmission = CourseSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            $course = Course::query()->lockForUpdate()->findOrFail($lockedSubmission->course_id);
            abort_if($lockedSubmission->status !== 'pending', 409, 'This submission is no longer awaiting review.');
            abort_if($lockedSubmission->instructor_id === $request->user()->id, 403, 'Administrators cannot reject their own course.');

            if ($lockedSubmission->course_version_id) {
                $version = CourseVersion::query()->lockForUpdate()->findOrFail($lockedSubmission->course_version_id);
                abort_if($version->course_id !== $course->id || $version->status !== 'pending' || $course->status !== 'published', 409, 'This revision is no longer awaiting review.');
                $version->update([
                    'status' => 'rejected',
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => trim($request->validated()['reason']),
                ]);
            } else {
                abort_if($course->status !== 'draft' || $course->active_version_id, 409, 'This submission is no longer awaiting first publication.');
            }

            $lockedSubmission->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => trim($request->validated()['reason']),
            ]);

            return $lockedSubmission->fresh();
        });

        return response()->json(['message' => 'Course submission rejected.', 'submission' => $rejected]);
    }

    public function downloadResource(int $submission, int $resource)
    {
        $this->ensureSchema();
        $submission = CourseSubmission::query()->findOrFail($submission);
        $resource = CourseResource::query()->findOrFail($resource);
        $expectedCourseId = $submission->courseVersion?->version_course_id ?? $submission->course_id;
        abort_unless($submission->status === 'pending' && $resource->course_id === $expectedCourseId, 404);
        abort_unless($resource->storage_key && Storage::disk('course_materials')->exists($resource->storage_key), 404);

        return Storage::disk('course_materials')->download($resource->storage_key, $resource->filename, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function resourceReviewData(CourseSubmission $submission): array
    {
        if ($submission->status !== 'pending' || ! Schema::hasTable('course_resources')) {
            return [];
        }

        $courseId = $submission->courseVersion?->version_course_id ?? $submission->course_id;

        return CourseResource::query()->where('course_id', $courseId)
            ->orderBy('id')->get()
            ->map(fn (CourseResource $resource) => [
                'id' => $resource->id,
                'title' => $resource->title,
                'description' => $resource->description,
                'url' => $resource->url,
                'filename' => $resource->filename,
                'download_url' => $resource->storage_key
                    ? route('admin.course-submissions.resources.download', [$submission, $resource])
                    : null,
            ])
            ->all();
    }

    private function ensureSchema(): void
    {
        abort_unless(Schema::hasTable('course_submissions'), 503, 'Course approval is unavailable until its database migration is applied.');
        abort_unless(Schema::hasTable('course_versions'), 503, 'Course revisions are unavailable until their database migration is applied.');
    }
}
