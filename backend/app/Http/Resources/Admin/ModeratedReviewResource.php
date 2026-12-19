<?php

namespace App\Http\Resources\Admin;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ModeratedReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $detail = $request->route('id') !== null;
        $target = $this->reviewable;
        $isCourse = $this->reviewable_type === (new Course)->getMorphClass();

        return [
            'id' => $this->id,
            'student' => ['id' => $this->user?->id, 'name' => $this->user?->name, 'email' => $this->user?->email, 'avatar_url' => $this->user?->avatar_url],
            'target' => ['id' => $this->reviewable_id, 'type' => $isCourse ? 'course' : 'instructor',
                'name' => $isCourse ? $target?->title : $target?->name],
            'rating' => $this->rating,
            'comment' => $detail ? $this->comment : str($this->comment ?? '')->limit(100)->toString(),
            'is_hidden' => $this->is_hidden,
            'moderation_status' => $this->moderation_status,
            'analysis' => $this->when($detail, $this->moderation_data['analysis'] ?? null),
            'admin_decision' => $this->when($detail, $this->moderation_data['admin_decision'] ?? null),
            'history' => $this->when($detail, $this->moderation_data['history'] ?? []),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
