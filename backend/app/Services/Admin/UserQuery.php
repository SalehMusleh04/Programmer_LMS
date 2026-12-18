<?php

namespace App\Services\Admin;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class UserQuery
{
    public function filtered(array $filters): Builder
    {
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

        if (($filters['role'] ?? null) === 'instructor' && isset($filters['min_rating'])) {
            $query->whereIn('id', Review::query()
                ->select('reviewable_id')
                ->where('reviewable_type', (new User)->getMorphClass())
                ->groupBy('reviewable_id')
                ->havingRaw('AVG(rating) >= ?', [$filters['min_rating']]));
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

        return $query;
    }
}
