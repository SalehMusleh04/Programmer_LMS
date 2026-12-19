<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserIndexRequest;
use App\Http\Resources\Admin\UserResource;
use App\Models\User;
use App\Services\Admin\RoleAccountDetails;
use App\Services\Admin\UserManagementService;
use App\Services\Admin\UserQuery;
use App\Services\Admin\UserStatistics;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoleAccountController extends Controller
{
    public function index(UserIndexRequest $request, UserQuery $users): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $role = $request->route('account_role');
        $query = $users->filtered(['role' => $role] + $filters);

        return UserResource::collection($query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)
            ->appends($filters));
    }

    public function statistics(Request $request, UserStatistics $statistics): array
    {
        return ['data' => $statistics->get($request->route('account_role'))];
    }

    public function show(Request $request, RoleAccountDetails $details, int $id): UserResource
    {
        $role = $request->route('account_role');
        $sections = $role === 'instructor'
            ? 'published_courses,draft_courses,enrollments,applications'
            : 'enrollments,quiz_results,payments,reviews,certificates';
        $validated = $request->validate([
            'pages' => ['sometimes', 'array:'.$sections],
            'pages.*' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $user = User::where('role', $role)->findOrFail($id);

        return (new UserResource($user))->additional([
            'profile' => $details->get($user, $validated['pages'] ?? []),
        ]);
    }

    public function ban(Request $request, UserManagementService $accounts, int $id): UserResource
    {
        return new UserResource($accounts->ban($request->user(), $id, $request->route('account_role')));
    }

    public function unban(Request $request, UserManagementService $accounts, int $id): UserResource
    {
        return new UserResource($accounts->unban($request->user(), $id, $request->route('account_role')));
    }
}
