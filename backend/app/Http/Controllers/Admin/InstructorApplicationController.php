<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InstructorApplicationIndexRequest;
use App\Http\Requests\Admin\RejectInstructorApplicationRequest;
use App\Http\Resources\Admin\InstructorApplicationResource;
use App\Models\InstructorApplication;
use App\Services\Admin\InstructorApplicationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InstructorApplicationController extends Controller
{
    public function __construct(
        private readonly InstructorApplicationService $service
    ) {}

    public function index(
        InstructorApplicationIndexRequest $request
    ): AnonymousResourceCollection {
        $filters = $request->validated();

        $query = InstructorApplication::query()
            ->with(['user', 'reviewer']);

        $search = trim($filters['search'] ?? '');

        if ($search !== '') {
            $escapedSearch = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $search
            );

            $pattern = '%'.$escapedSearch.'%';

            $query->whereHas('user', function ($query) use ($pattern) {
                $query->where(function ($query) use ($pattern) {
                    $query->whereRaw(
                        "name LIKE ? ESCAPE '!'",
                        [$pattern]
                    )->orWhereRaw(
                        "email LIKE ? ESCAPE '!'",
                        [$pattern]
                    );
                });
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['specialization'])) {
            $query->where(
                'specialization',
                $filters['specialization']
            );
        }

        if (! empty($filters['submitted_from'])) {
            $query->whereDate(
                'created_at',
                '>=',
                $filters['submitted_from']
            );
        }

        if (! empty($filters['submitted_to'])) {
            $query->whereDate(
                'created_at',
                '<=',
                $filters['submitted_to']
            );
        }

        $applications = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)
            ->appends($filters);

        return InstructorApplicationResource::collection(
            $applications
        );
    }

    public function show(int $id): InstructorApplicationResource
    {
        $application = InstructorApplication::query()
            ->with(['user', 'reviewer'])
            ->findOrFail($id);

        $history = InstructorApplication::query()
            ->where('user_id', $application->user_id)
            ->where('id', '!=', $application->id)
            ->with('reviewer')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'history_page');

        return (new InstructorApplicationResource($application))
            ->additional([
                'history' => [
                    'data' => InstructorApplicationResource::collection(
                        $history->getCollection()
                    ),
                    'current_page' => $history->currentPage(),
                    'last_page' => $history->lastPage(),
                    'per_page' => $history->perPage(),
                    'total' => $history->total(),
                ],
            ]);
    }

    public function approve(
        Request $request,
        int $id
    ): InstructorApplicationResource {
        $application = $this->service->approve(
            $request->user(),
            $id
        );

        return (new InstructorApplicationResource($application))
            ->additional([
                'message' => 'Instructor application approved successfully.',
            ]);
    }

    public function reject(
        RejectInstructorApplicationRequest $request,
        int $id
    ): InstructorApplicationResource {
        $application = $this->service->reject(
            $request->user(),
            $id,
            $request->validated('admin_note')
        );

        return (new InstructorApplicationResource($application))
            ->additional([
                'message' => 'Instructor application rejected successfully.',
            ]);
    }
}
