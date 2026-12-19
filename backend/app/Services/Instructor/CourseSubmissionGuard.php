<?php

namespace App\Services\Instructor;

use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\CourseVersion;
use Illuminate\Support\Facades\Schema;

class CourseSubmissionGuard
{
    public function assertEditable(Course $course): void
    {
        if ($course->canonical_course_id) {
            $version = CourseVersion::query()->where('version_course_id', $course->id)->first();
            abort_unless($version && in_array($version->status, ['draft', 'rejected'], true), 409, 'This approved or submitted course revision is locked.');
            $canonicalId = (int) $course->canonical_course_id;
        } else {
            abort_if($course->status !== 'draft', 409, 'Published and archived courses cannot be edited directly. Create a revision first.');
            $canonicalId = (int) $course->id;
        }

        abort_if(Schema::hasTable('course_submissions') &&
            CourseSubmission::where('course_id', $canonicalId)->where('status', 'pending')->exists(),
            409,
            'This course is under review. Editing is locked until the review is complete.'
        );
    }
}
