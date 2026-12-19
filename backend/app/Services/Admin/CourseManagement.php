<?php

namespace App\Services\Admin;

use App\Models\Course;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CourseManagement
{
    public function query(array $filters = []): Builder
    {
        $query = Course::query()->canonical()
            ->select(['id', 'title', 'instructor_id', 'category_id', 'status', 'level', 'price', 'created_at'])
            ->with(['instructor:id,name', 'category:id,name,slug'])
            ->withCount(['enrollments', 'reviews'])
            ->withAvg('reviews', 'rating');

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn (Builder $query) => $query->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('instructor', fn (Builder $instructor) => $instructor->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])));
        }

        foreach (['category_id', 'status', 'level'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        return $query
            ->when(isset($filters['min_price']), fn (Builder $query) => $query->where('price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn (Builder $query) => $query->where('price', '<=', $filters['max_price']))
            ->when(isset($filters['min_rating']), fn (Builder $query) => $query->whereIn('id', Review::query()
                ->select('reviewable_id')->where('reviewable_type', (new Course)->getMorphClass())
                ->groupBy('reviewable_id')->havingRaw('AVG(rating) >= ?', [$filters['min_rating']])))
            ->when(isset($filters['created_from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['created_from']))
            ->when(isset($filters['created_to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['created_to']));
    }

    public function details(int $id): Course
    {
        $quizFields = 'id,quizzable_id,quizzable_type,title,pass_score,is_ai_generated,is_published';
        $questionFields = 'id,quiz_id,question_text,type';
        $course = $this->query()->addSelect('description')->addSelect('active_version_id')->findOrFail($id);
        $content = $course->activeVersion?->versionCourse ?? $course;
        $content->load([
            'sections:id,course_id,title,order',
            'sections.lessons:id,section_id,title,type,duration,order,content,video_url',
            'quizzes:'.$quizFields,
            'quizzes.questions:'.$questionFields,
            'sections.quizzes:'.$quizFields,
            'sections.quizzes.questions:'.$questionFields,
            'sections.lessons.quizzes:'.$quizFields,
            'sections.lessons.quizzes.questions:'.$questionFields,
        ]);

        $course->setRelation('sections', $content->sections);
        $course->setRelation('quizzes', $content->quizzes);
        $course->unsetRelation('activeVersion');

        $course->setAttribute('sales', $course->payments()->where('status', 'paid')
            ->selectRaw('UPPER(currency) AS currency, SUM(amount) AS amount, COUNT(*) AS count')
            ->groupByRaw('UPPER(currency)')->orderBy('currency')->get());
        $reason = $course->status === 'published' ? $this->unpublishBlockReason($course) : null;
        $course->setAttribute('unpublish_blocked', $reason !== null);
        $course->setAttribute('unpublish_block_reason', $reason);

        return $course;
    }

    public function unpublish(int $id): Course
    {
        return DB::transaction(function () use ($id) {
            $course = Course::query()->canonical()->lockForUpdate()->findOrFail($id);
            abort_unless($course->status === 'published', 409, 'Only published courses can be unpublished.');

            $reason = $this->unpublishBlockReason($course);
            abort_if($reason !== null, 409, $reason);

            $course->status = 'draft';
            $course->save();

            return $course;
        }, 3);
    }

    private function unpublishBlockReason(Course $course): ?string
    {
        if ($course->active_version_id !== null) {
            return 'This course has an active version and cannot be unpublished.';
        }

        // Unpublishing could interrupt access to published content.
        return ($course->enrollments()->exists()
            || $course->payments()->whereIn('status', ['pending', 'paid'])->exists())
            ? 'This course has enrollments or payments. Unpublishing could interrupt student access.'
            : null;
    }
}
