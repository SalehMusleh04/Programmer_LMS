<?php

namespace App\Services\Admin;

use App\Models\Course;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ReviewReporting
{
    public function listing(array $filters): Builder
    {
        $scope = $this->scope($filters)->with(['user:id,name,email,avatar', 'reviewable']);
        if ($queue = $filters['queue'] ?? null) {
            $this->queue($scope, $queue);
        }
        if ($visibility = $filters['visibility'] ?? null) {
            $scope->where('is_hidden', $visibility === 'hidden');
        }
        $scope->when($filters['rating'] ?? null, fn ($q, $rating) => $q->where('rating', $rating))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('moderation_status', $status));
        if ($term = trim($filters['search'] ?? '')) {
            $scope->where(function (Builder $q) use ($term) {
                $q->where('comment', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))
                    ->orWhereHasMorph('reviewable', [Course::class, User::class],
                        fn ($target, $type) => $target->where($type === Course::class ? 'title' : 'name', 'like', "%{$term}%"));
                if (ctype_digit($term)) {
                    $q->orWhere('id', $term);
                }
            });
        }

        $sort = $filters['sort'] ?? 'newest';
        if (in_array($sort, ['highest', 'lowest'], true)) {
            $scope->orderBy('rating', $sort === 'highest' ? 'desc' : 'asc');
        }

        return $scope->orderBy('created_at', $sort === 'oldest' ? 'asc' : 'desc')->orderByDesc('id');
    }

    public function statistics(array $filters): array
    {
        $base = $this->scope($filters);
        $visible = (clone $base)->where('is_hidden', false);
        $counts = (clone $visible)->selectRaw('rating, COUNT(*) AS aggregate')->groupBy('rating')->pluck('aggregate', 'rating');

        return [
            'total' => $base->count(),
            'hidden' => (clone $base)->where('is_hidden', true)->count(),
            'average' => $counts->isEmpty() ? null : round((float) $visible->avg('rating'), 2),
            'distribution' => array_map(fn ($rating) => ['rating' => $rating, 'count' => (int) ($counts[$rating] ?? 0)], [5, 4, 3, 2, 1]),
            'awaiting' => $this->queue(clone $base, 'awaiting')->count(),
            'human' => $this->queue(clone $base, 'human')->count(),
            'failed' => (clone $base)->where('moderation_status', 'failed')->count(),
        ];
    }

    public static function hidingEvents(Review $review): array
    {
        return array_values(array_filter($review->moderation_data['history'] ?? [], fn ($event) =>
            ($event['is_hidden'] ?? false) && ($event['previous_hidden'] ?? null) === false));
    }

    public static function needsHiddenReview(Review $review, array $hides): bool
    {
        return $review->is_hidden && (end($hides)['source'] ?? null) === 'ai'
            && $review->moderation_status !== 'failed' && empty($review->moderation_data['admin_decision']);
    }
    private function queue(Builder $query, string $queue): Builder
    {
        if ($queue === 'hidden_human') {
            $query->where('is_hidden', true)->where('moderation_status', '!=', 'failed');
            $ids = [];
            foreach ((clone $query)->setEagerLoads([])->whereNotNull('moderation_data')
                ->select(['id', 'is_hidden', 'moderation_status', 'moderation_data'])->lazyById(250) as $review) {
                if (self::needsHiddenReview($review, self::hidingEvents($review))) {
                    $ids[] = $review->id;
                }
            }

            return $query->whereIntegerInRaw('id', $ids);
        }

        return $queue === 'awaiting'
            ? $query->whereIn('moderation_status', ['pending', 'analyzing'])
            : $query->where('moderation_status', 'flagged')->where('moderation_data->analysis->needs_human', true);
    }

    private function scope(array $filters): Builder
    {
        return Review::withoutGlobalScope(Review::VISIBILITY_SCOPE)
            ->when($filters['target'] ?? null, fn ($q, $target) => $q->where('reviewable_type',
                $target === 'course' ? (new Course)->getMorphClass() : (new User)->getMorphClass()))
            ->when($filters['from'] ?? null, fn ($q, $value) => $q->where('created_at', '>=', $value.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $value) => $q->where('created_at', '<', Carbon::parse($value, 'UTC')->addDay()->startOfDay()));
    }
}
