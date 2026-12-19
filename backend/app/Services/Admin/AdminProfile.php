<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminProfile
{
    public function update(User $actor, array $data, ?UploadedFile $avatar): User
    {
        $path = $avatar?->store('admin-avatars/'.$actor->id, 'public');
        if ($avatar !== null && !$path) {
            throw ValidationException::withMessages(['avatar' => 'Unable to store the profile picture.']);
        }

        try {
            [$user, $old] = DB::transaction(function () use ($actor, $data, $path) {
                $user = User::query()->lockForUpdate()->findOrFail($actor->id);
                $old = $user->avatar;
                if (array_key_exists('name', $data)) {
                    $user->name = $data['name'];
                }
                if (isset($data['email']) && $user->email !== $data['email']) {
                    $this->confirmPassword($user, $data['current_password'] ?? '');
                    $user->forceFill(['email' => $data['email'], 'email_verified_at' => null]);
                }
                if ($path !== null) {
                    $user->avatar = $path;
                }
                $user->save();

                return [$user, $old];
            }, 3);
        } catch (Throwable $error) {
            if (is_string($path)) {
                $this->deleteAvatar($path);
            }
            if ($error instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['email' => 'This email address is already in use.']);
            }
            throw $error;
        }

        if ($path !== null && is_string($old) && preg_match('~^admin-avatars/'.$actor->id.'/[a-zA-Z0-9]+\.(?:jpe?g|png|webp)$~D', $old)
            && !User::query()->where('avatar', $old)->exists()) {
            $this->deleteAvatar($old);
        }

        return $user;
    }

    public function changePassword(User $actor, string $current, string $next): void
    {
        DB::transaction(function () use ($actor, $current, $next) {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            $this->confirmPassword($user, $current);
            $user->password = Hash::make($next);
            $user->save();
            $tokenId = $actor->currentAccessToken()->id ?? null;
            $user->tokens()->when($tokenId !== null, fn ($query) => $query->where('id', '!=', $tokenId))->delete();
        }, 3);
    }

    private function confirmPassword(User $user, string $current): void
    {
        if (!Hash::check($current, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }
    }

    private function deleteAvatar(string $path): void
    {
        try {
            Storage::disk('public')->delete($path);
        } catch (Throwable) {
            // An unavailable disk must not roll back a successful profile update.
        }
    }
}
