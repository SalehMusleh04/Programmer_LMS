<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\InstructorProfileRequest;
use App\Http\Requests\Instructor\UpdateInstructorEmailRequest;
use App\Http\Requests\Instructor\UpdateInstructorPasswordRequest;
use App\Models\InstructorApplication;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class InstructorProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'instructor', 403);

        return response()->json($this->payload($request->user()));
    }

    public function update(InstructorProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($request, $user, $data) {
            $userData = Arr::only($data, ['name', 'phone', 'bio']);

            if ($request->hasFile('avatar')) {
                if ($user->avatar) {
                    Storage::disk('public')->delete($user->avatar);
                }
                $userData['avatar'] = $request->file('avatar')->store('avatars', 'public');
            }

            if ($userData) {
                $user->update($userData);
            }

            $appData = Arr::only($data, [
                'specialization',
                'experience_years',
                'portfolio_url',
                'github_url',
            ]);

            if ($request->hasFile('cv_file')) {
                $appData['cv_file'] = $request->file('cv_file')->store('cvs', 'public');
            }

            if ($appData) {
                $application = $this->application($user)
                    ?: (new InstructorApplication)->forceFill([
                        'user_id'     => $user->id,
                        'status'      => 'approved',
                        'reviewed_at' => now(),
                    ]);

                if (isset($appData['cv_file']) && $application->cv_file) {
                    Storage::disk('public')->delete($application->cv_file);
                }

                $application->fill($appData)->save();
            }
        });

        return response()->json([
            'message' => 'Profile updated successfully.',
            ...$this->payload($user->fresh()),
        ]);
    }

    public function updateEmail(UpdateInstructorEmailRequest $request): JsonResponse
    {
        $user = $request->user();

        $user->update([
            'email'             => $request->validated('email'),
            'email_verified_at' => null, 
        ]);

        if (method_exists($user, 'sendEmailVerificationNotification')) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json([
            'message' => 'Email updated. Please verify your new email address.',
            'email'   => $user->email,
        ]);
    }

    public function updatePassword(UpdateInstructorPasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        $user->update([
            'password' => Hash::make($request->validated('password')),
        ]);

        $currentTokenId = $user->currentAccessToken()?->id;
        $user->tokens()
            ->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))
            ->delete();

        return response()->json(['message' => 'Password updated successfully.']);
    }


    private function application(User $user): ?InstructorApplication
    {
        return InstructorApplication::where('user_id', $user->id)->latest()->first();
    }

    private function payload(User $user): array
    {
        $application = $this->application($user);

        return [
            'profile' => [
                'id'             => $user->id,
                'name'           => $user->name,
                'email'          => $user->email,
                'email_verified' => $user->email_verified_at !== null,
                'phone'          => $user->phone,
                'bio'            => $user->bio,
                'avatar'         => HomeController::fileUrl($user->avatar),
                'status'         => $user->status,
                'joined_at'      => $user->created_at,
            ],
            'application' => $application ? [
                'specialization'   => $application->specialization,
                'experience_years' => $application->experience_years,
                'cv_file'          => HomeController::fileUrl($application->cv_file),
                'portfolio_url'    => $application->portfolio_url,
                'github_url'       => $application->github_url,
                'status'           => $application->status,
                'admin_note'       => $application->admin_note,
                'reviewed_at'      => $application->reviewed_at,
            ] : null,
        ];
    }
}