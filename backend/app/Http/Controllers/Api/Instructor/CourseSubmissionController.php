<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\SubmitForApprovalRequest;
use App\Models\Course;
use App\Models\CourseVersion;
use App\Models\CourseSubmission;
use App\Services\Instructor\CourseReadinessService;
use App\Services\Instructor\CourseRevisionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CourseSubmissionController extends Controller
{
    public function __construct(
        private readonly CourseReadinessService $readiness,
        private readonly CourseRevisionService $revisions,
    ) {}

    public function readiness(SubmitForApprovalRequest $request, Course $course)
    {
        $this->ensureSchema();
        $this->revisions->assertAvailable();
        $workspace = $this->revisions->readWorkspace($course);
        $version = $workspace->canonical_course_id
            ? CourseVersion::query()->where('version_course_id', $workspace->id)->first()
            : null;
        $canSubmit = $course->status === 'draft'
            || in_array($version?->status, ['draft', 'rejected'], true);
        $canStartRevision = $course->status === 'published'
            && ! in_array($version?->status, ['draft', 'pending', 'rejected'], true);
        return response()->json([
            'course' => $this->revisions->present($course, $workspace),
            'approval_supported' => $canSubmit,
            'can_start_revision' => $canStartRevision,
            'revision_message' => $course->status === 'published'
                ? 'Changes are prepared in an isolated copy. The approved version remains live until an administrator approves the revision.'
                : null,
            'readiness' => $this->readiness->evaluate($workspace),
            'latest_submission' => $course->submissions()->latest('revision_number')->first(),
            'active_version' => $course->activeVersion?->only(['id', 'version_number', 'status', 'activated_at']),
        ]);
    }

    public function history(SubmitForApprovalRequest $request, Course $course)
    {
        $this->ensureSchema();
        $course = $this->revisions->canonical($course);
        return response()->json([
            'submissions' => $course->submissions()
                ->orderByDesc('revision_number')
                ->get(['id', 'revision_number', 'status', 'snapshot_hash', 'submitted_at', 'reviewed_at', 'rejection_reason']),
        ]);
    }

    public function beginRevision(SubmitForApprovalRequest $request, Course $course)
    {
        $this->ensureSchema();
        $version = $this->revisions->begin($course, $request->user());

        return response()->json([
            'message' => 'Revision workspace is ready. Your approved version remains unchanged.',
            'course_version' => $version->only(['id', 'course_id', 'version_course_id', 'version_number', 'status', 'parent_version_id']),
            'course_id' => $version->course_id,
        ], 201);
    }

    public function submit(SubmitForApprovalRequest $request, Course $course)
    {
        $this->ensureSchema();
        $this->revisions->assertAvailable();
        $submission = DB::transaction(function () use ($request, $course) {
            $lockedCourse = Course::query()->lockForUpdate()->findOrFail($course->id);
            abort_unless($lockedCourse->instructor_id === $request->user()->id, 404);
            abort_unless($lockedCourse->canonical_course_id === null, 404);
            abort_unless(in_array($lockedCourse->status, ['draft', 'published'], true), 409, 'Archived courses cannot be submitted.');
            abort_if($lockedCourse->submissions()->where('status', 'pending')->exists(), 409, 'This course already has a submission awaiting review.');

            $version = null;
            $editableCourse = $lockedCourse;
            if ($lockedCourse->status === 'published') {
                $version = $lockedCourse->versions()->whereIn('status', ['draft', 'rejected'])->orderByDesc('version_number')->lockForUpdate()->first();
                abort_unless($version, 409, 'Create a revision before submitting changes to a published course.');
                if ($version->status === 'rejected') {
                    $version->update(['status' => 'draft', 'rejection_reason' => null]);
                }
                $editableCourse = Course::query()->lockForUpdate()->findOrFail($version->version_course_id);
            }

            $readiness = $this->readiness->evaluate($editableCourse);
            if (! $readiness['ready']) {
                return ['readiness_error' => $readiness];
            }

            $snapshot = $this->readiness->snapshot($editableCourse);
            $encoded = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $revisionNumber = ((int) $lockedCourse->submissions()->max('revision_number')) + 1;

            if ($version) {
                $version->update(['status' => 'pending', 'submitted_at' => now()]);
            }

            return CourseSubmission::create([
                'course_id' => $lockedCourse->id,
                'course_version_id' => $version?->id,
                'instructor_id' => $request->user()->id,
                'revision_number' => $revisionNumber,
                'status' => 'pending',
                'snapshot' => $snapshot,
                'snapshot_hash' => hash('sha256', $encoded),
                'submitted_at' => now(),
            ]);
        });

        if (is_array($submission) && isset($submission['readiness_error'])) {
            return response()->json([
                'message' => 'Complete the required course information before submitting.',
                'readiness' => $submission['readiness_error'],
            ], 422);
        }

        return response()->json([
            'message' => 'Course submitted for administrative review.',
                'submission' => $submission->only(['id', 'course_id', 'course_version_id', 'revision_number', 'status', 'snapshot_hash', 'submitted_at']),
        ], 201);
    }

    private function ensureSchema(): void
    {
        abort_unless(Schema::hasTable('course_submissions'), 503, 'Course approval is unavailable until its database migration is applied.');
    }
}
