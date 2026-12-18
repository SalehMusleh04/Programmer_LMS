<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    // GET /api/profile -> my info + small stats
    public function show(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'user'  => $user,
            'stats' => [
                'enrolled'     => Enrollment::where('user_id', $user->id)->count(),
                'completed'    => Enrollment::where('user_id', $user->id)->whereNotNull('completed_at')->count(),
                'certificates' => Certificate::where('user_id', $user->id)->count(),
                'reviews'      => $user->writtenReviews()->count(),
            ],
        ]);
    }

    // POST /api/profile  (multipart/form-data because of the avatar file)
    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name'          => 'required|string|max:255',
            // ignore($user->id): my own phone is not "taken"
            'phone'         => ['nullable', 'string', 'max:20', Rule::unique('users')->ignore($user->id)],
            'bio'           => 'nullable|string|max:1000',
            'avatar'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048', // 2MB
            'remove_avatar' => 'nullable|boolean',
        ]);

        // new photo -> delete the old one, save the new one
        if ($request->hasFile('avatar')) {
            if ($user->avatar) Storage::disk('public')->delete($user->avatar);
            $user->avatar = $request->file('avatar')->store('avatars', 'public');
        } elseif ($request->boolean('remove_avatar') && $user->avatar) {
            Storage::disk('public')->delete($user->avatar);
            $user->avatar = null;
        }

        $user->name  = $data['name'];
        $user->phone = $data['phone'] ?? null;
        $user->bio   = $data['bio'] ?? null;
        $user->save();

        return response()->json(['user' => $user->fresh(), 'message' => 'Profile updated.']);
    }

    // PUT /api/profile/password
    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password', // Laravel checks it against the logged-in user
            'password'         => 'required|string|min:8|confirmed|different:current_password',
        ]);

        $user = $request->user();
        $user->password = Hash::make($data['password']);
        $user->save();

        // log out every other device, keep this one
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Password changed.']);
    }

    // GET /api/profile/payments -> my payment history (from step 3)
    public function payments(Request $request)
    {
        $payments = Payment::where('user_id', $request->user()->id)
            ->with('course:id,title')
            ->latest()
            ->get(['id', 'course_id', 'amount', 'currency', 'status', 'created_at']);

        return response()->json($payments);
    }
}