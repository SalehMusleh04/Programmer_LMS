<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    // GET /api/{type}/{id}/reviews   type = courses | instructors   (public)
    public function index(Request $request, string $type, int $id)
    {
        $target = $this->findTarget($type, $id);

        // summary: average, count, and how many 5★, 4★ ...
        $counts = $target->reviews()
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribution = [];
        foreach ([5, 4, 3, 2, 1] as $star) {
            $distribution[$star] = (int) ($counts[$star] ?? 0);
        }

        $reviews = $target->reviews()
            ->with('user:id,name,avatar')
            ->latest()
            ->paginate(5)
            ->through(fn ($review) => $this->format($review));

        // public route, but if the student sent a token we can still know who they are
        $user = auth('sanctum')->user();

        return response()->json([
            'summary' => [
                'average'      => round((float) $target->reviews()->avg('rating'), 1),
                'count'        => array_sum($distribution),
                'distribution' => $distribution,
            ],
            'reviews'    => $reviews,
            'my_review'  => $user ? $this->format($target->reviews()->withoutGlobalScope(Review::VISIBILITY_SCOPE)->where('user_id', $user->id)->first()) : null,
            'can_review' => $user ? $this->canReview($user, $target) : false,
        ]);
    }

    // POST /api/{type}/{id}/reviews  (student) -> add, or edit if they already reviewed
    public function store(Request $request, string $type, int $id)
    {
        $target = $this->findTarget($type, $id);
        $user   = $request->user();

        if (! $this->canReview($user, $target)) {
            return response()->json(['message' => 'Complete the course before leaving a review.'], 403);
        }

        $data = $request->validate([
            'rating'  => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
        ]);

        // one review per student per course/instructor (same as the unique index in the migration)
        $review = DB::transaction(function () use ($target, $user, $data) {
            $query = $target->reviews()->withoutGlobalScope(Review::VISIBILITY_SCOPE);
            $review = (clone $query)->where('user_id', $user->id)->lockForUpdate()->first();
            if (!$review) {
                $review = $query->createOrFirst(['user_id' => $user->id], $data);
                if ($review->wasRecentlyCreated) {
                    return $review;
                }
                $review = $query->whereKey($review->id)->lockForUpdate()->firstOrFail();
            }

            $review->fill($data);
            if ($review->isDirty(['rating', 'comment'])) {
                $moderation = ($review->moderation_data ?? []) + ['version' => 1, 'revision' => 1, 'history' => []];
                $moderation['revision']++;
                unset($moderation['analysis']);
                $review->forceFill(['moderation_status' => 'pending', 'moderation_data' => $moderation])->save();
            }

            return $review;
        }, 3);

        return response()->json($this->format($review->load('user:id,name,avatar')), $review->wasRecentlyCreated ? 201 : 200);
    }

    // DELETE /api/reviews/{review}  (only the owner)
    public function destroy(Request $request, string $review)
    {
        abort_unless(ctype_digit($review), 404);

        return DB::transaction(function () use ($request, $review) {
            $record = Review::withoutGlobalScope(Review::VISIBILITY_SCOPE)->lockForUpdate()->findOrFail($review);
            if ($record->user_id !== $request->user()->id) {
                return response()->json(['message' => 'You can only delete your own review.'], 403);
            }
            $record->delete();

            return response()->json(['message' => 'Review deleted.']);
        }, 3);
    }

    // ---------- helpers ----------

    // "courses" -> a published Course, "instructors" -> an active instructor
    private function findTarget(string $type, int $id): Model
    {
        return match ($type) {
            'courses'     => Course::where('status', 'published')->findOrFail($id),
            'instructors' => User::where('role', 'instructor')->where('status', 'active')->findOrFail($id),
            default       => abort(404),
        };
    }

    // course: completed enrollment / instructor: completed enrollment in one of their courses
    private function canReview(User $user, Model $target): bool
    {
        if (! $user->isStudent()) return false;

        if ($target instanceof Course) {
            return Enrollment::where('user_id', $user->id)->where('course_id', $target->id)->whereNotNull('completed_at')->exists();
        }

        return Enrollment::where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->whereHas('course', fn ($q) => $q->where('instructor_id', $target->id))
            ->exists();
    }

    private function format(?Review $review): ?array
    {
        if (! $review) return null;

        return [
            'id'         => $review->id,
            'rating'     => $review->rating,
            'comment'    => $review->comment,
            'created_at' => $review->created_at,
            'updated_at' => $review->updated_at,
            'user'       => $review->user ? [
                'id'     => $review->user->id,
                'name'   => $review->user->name,
                'avatar' => HomeController::fileUrl($review->user->avatar),
            ] : null,
        ];
    }
}
