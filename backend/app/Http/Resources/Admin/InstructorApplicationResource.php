<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InstructorApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'user_id' => $this->user_id,

            'specialization' => $this->specialization,

            'experience_years' => $this->experience_years,

            'portfolio_url' => $this->portfolio_url,

            'github_url' => $this->github_url,

            'status' => $this->status,

            'admin_note' => $this->admin_note,

            'reviewed_by' => $this->reviewed_by,

            'reviewed_at' => $this->reviewed_at?->toISOString(),

            'created_at' => $this->created_at?->toISOString(),

            'updated_at' => $this->updated_at?->toISOString(),

            'has_cv' => filled($this->cv_file),

            'cv_url' => $this->cv_file
                ? url("/api/instructor-applications/{$this->id}/cv")
                : null,

            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                    'phone' => $this->user->phone,
                    'avatar_url' => $this->user->avatar_url,
                    'role' => $this->user->role,
                    'status' => $this->user->status,
                ];
            }),

            'reviewer' => $this->whenLoaded('reviewer', function () {
                return [
                    'id' => $this->reviewer->id,
                    'name' => $this->reviewer->name,
                ];
            }),
        ];
    }
}
