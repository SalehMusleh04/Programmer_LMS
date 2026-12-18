<?php

namespace App\Services\Admin;

use App\Models\InstructorApplication;
use Illuminate\Database\Eloquent\Builder;

class InstructorApplicationQuery
{
    public function filtered(array $filters): Builder
    {
        $query = InstructorApplication::query();
        $search = trim($filters['search'] ?? '');

        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

            $query->whereHas('user', function (Builder $query) use ($pattern) {
                $query->where(function (Builder $query) use ($pattern) {
                    $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern]);
                });
            });
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['specialization']) && $filters['specialization'] !== '') {
            $query->whereRaw('TRIM(specialization) = ?', [$filters['specialization']]);
        }

        if (! empty($filters['submitted_from'])) {
            $query->whereDate('created_at', '>=', $filters['submitted_from']);
        }

        if (! empty($filters['submitted_to'])) {
            $query->whereDate('created_at', '<=', $filters['submitted_to']);
        }

        return $query;
    }

    public function newestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function specializations(): array
    {
        return InstructorApplication::query()
            ->selectRaw('TRIM(specialization) AS specialization')
            ->whereRaw("TRIM(specialization) <> ''")
            ->distinct()
            ->orderBy('specialization')
            ->get()
            ->pluck('specialization')
            ->filter(fn (string $value) => preg_match('/[^\s\p{Z}]/u', $value) === 1)
            ->values()
            ->all();
    }
}
