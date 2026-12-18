<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserManagementService
{
    public function ban(User $actor, int $userId, ?string $role = null): User
    {
        return DB::transaction(function () use ($actor, $userId, $role) {
            $user = User::query()
                ->when($role, fn ($query) => $query->where('role', $role))
                ->lockForUpdate()
                ->findOrFail($userId);

            $this->ensureManageable($actor, $user);

            if ($user->status !== 'banned') {
                $user->status = 'banned';
                $user->save();
            }

            $user->tokens()->delete();

            return $user;
        });
    }

    public function unban(User $actor, int $userId, ?string $role = null): User
    {
        return DB::transaction(function () use ($actor, $userId, $role) {
            $user = User::query()
                ->when($role, fn ($query) => $query->where('role', $role))
                ->lockForUpdate()
                ->findOrFail($userId);

            $this->ensureManageable($actor, $user);

            abort_if(
                $user->status !== 'banned',
                409,
                'This user is not banned.'
            );

            $user->status = $this->resolveUnbanStatus($user);
            $user->save();

            $user->tokens()->delete();

            return $user;
        });
    }

    private function ensureManageable(User $actor, User $target): void
    {
        abort_unless(
            $actor->role === 'admin' && $actor->status === 'active',
            403,
            'Forbidden.'
        );

        abort_if(
            $actor->id === $target->id || $target->role === 'admin',
            403,
            'Admin accounts cannot be banned or unbanned.'
        );

        abort_unless(
            in_array($target->role, ['student', 'instructor'], true),
            403,
            'This account cannot be managed.'
        );
    }

    private function resolveUnbanStatus(User $user): string
    {
        if ($user->role === 'student') {
            return 'active';
        }

        $latestApplication = $user->instructorApplications()
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        return $latestApplication?->status === 'approved'
            ? 'active'
            : 'pending';
    }
}
