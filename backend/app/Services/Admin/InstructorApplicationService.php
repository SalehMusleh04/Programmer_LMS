<?php

namespace App\Services\Admin;

use App\Models\InstructorApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class InstructorApplicationService
{
    public function approve(
        User $actor,
        int $applicationId
    ): InstructorApplication {
        return $this->review(
            $actor,
            $applicationId,
            'approved',
            null
        );
    }

    public function reject(
        User $actor,
        int $applicationId,
        string $note
    ): InstructorApplication {
        return $this->review(
            $actor,
            $applicationId,
            'rejected',
            $note
        );
    }

    private function review(
        User $actor,
        int $applicationId,
        string $status,
        ?string $note
    ): InstructorApplication {
        abort_unless(
            $actor->role === 'admin'
                && $actor->status === 'active',
            403,
            'Forbidden.'
        );

        return DB::transaction(function () use (
            $actor,
            $applicationId,
            $status,
            $note
        ) {
            // Identify the applicant before acquiring locks.
            $reference = InstructorApplication::query()
                ->select(['id', 'user_id'])
                ->findOrFail($applicationId);

            // Lock the user first to coordinate with Ban / Unban.
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($reference->user_id);

            // Lock the application before reviewing it.
            $application = InstructorApplication::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($applicationId);

            abort_unless(
                $user->role === 'instructor',
                409,
                'The applicant is not an instructor.'
            );

            abort_unless(
                $application->status === 'pending',
                409,
                'This application has already been reviewed.'
            );

            // Store only server-controlled review fields.
            $application->status = $status;
            $application->admin_note = $note;
            $application->reviewed_by = $actor->id;
            $application->reviewed_at = now();

            $application->save();

            // The latest application determines account eligibility.
            $latestApplication = $user->instructorApplications()
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();

            // Reviewing an application must never remove a ban.
            if ($user->status !== 'banned') {
                $user->status =
                    $latestApplication->status === 'approved'
                        ? 'active'
                        : 'pending';

                $user->save();
            }

            return $application->load([
                'user',
                'reviewer',
            ]);
        }, 3);
    }
}
