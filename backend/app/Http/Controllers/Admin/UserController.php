<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserIndexRequest;
use App\Http\Resources\Admin\UserResource;
use App\Models\User;
use App\Services\Admin\UserManagementService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userManagementService
    ) {}

    public function index(
        UserIndexRequest $request
    ): AnonymousResourceCollection {
        $filters = $request->validated();

        $query = User::query();

        $search = trim($filters['search'] ?? '');

        if ($search !== '') {
            $escapedSearch = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $search
            );

            $pattern = '%' . $escapedSearch . '%';

            $query->where(function ($query) use ($pattern) {
                $query->whereRaw(
                    "name LIKE ? ESCAPE '!'",
                    [$pattern]
                )->orWhereRaw(
                    "email LIKE ? ESCAPE '!'",
                    [$pattern]
                )->orWhereRaw(
                    "phone LIKE ? ESCAPE '!'",
                    [$pattern]
                );
            });
        }

        if (!empty($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['registered_from'])) {
            $query->whereDate(
                'created_at',
                '>=',
                $filters['registered_from']
            );
        }

        if (!empty($filters['registered_to'])) {
            $query->whereDate(
                'created_at',
                '<=',
                $filters['registered_to']
            );
        }

        $users = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)
            ->appends($filters);

        return UserResource::collection($users);
    }

    public function show(int $id): UserResource
    {
        $user = User::query()->findOrFail($id);

        return new UserResource($user);
    }

    public function ban(Request $request, int $id): UserResource
    {
        $user = $this->userManagementService->ban(
            $request->user(),
            $id
        );

        return (new UserResource($user))->additional([
            'message' => 'User banned successfully.',
        ]);
    }

    public function unban(Request $request, int $id): UserResource
    {
        $user = $this->userManagementService->unban(
            $request->user(),
            $id
        );

        return (new UserResource($user))->additional([
            'message' => 'User unbanned successfully.',
        ]);
    }
}