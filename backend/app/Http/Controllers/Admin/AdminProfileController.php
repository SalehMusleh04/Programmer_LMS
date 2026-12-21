<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminPasswordRequest;
use App\Http\Requests\Admin\AdminProfileRequest;
use App\Models\User;
use App\Services\Admin\AdminProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profile($request->user())]);
    }

    public function update(AdminProfileRequest $request, AdminProfile $profile): JsonResponse
    {
        $user = $profile->update($request->user(), $request->validated(), $request->file('avatar'));

        return response()->json(['data' => $this->profile($user), 'message' => 'Profile updated.']);
    }

    public function password(AdminPasswordRequest $request, AdminProfile $profile): JsonResponse
    {
        $profile->changePassword($request->user(), $request->validated('current_password'), $request->validated('password'));

        return response()->json(['message' => 'Password changed.']);
    }

    private function profile(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'avatar', 'avatar_url', 'role', 'created_at', 'email_verified_at']);
    }
}
