<?php

namespace App\Http\Resources;

use App\Http\Controllers\Api\HomeController;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicCourseResource extends JsonResource
{
    /**
     * Public catalog representation. Keep learning payload fields out of this
     * serializer; authorized player and instructor endpoints use their own data.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'thumbnail' => HomeController::fileUrl($this->thumbnail),
            'price' => (float) $this->price,
            'level' => $this->level,
            'status' => $this->status,
            'category' => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
            ] : null,
            'instructor' => $this->instructor ? [
                'id' => $this->instructor->id,
                'name' => $this->instructor->name,
                'avatar' => HomeController::fileUrl($this->instructor->avatar),
            ] : null,
            'sections' => $this->sections->map(fn ($section) => [
                'id' => $section->id,
                'original_section_id' => $section->original_section_id,
                'title' => $section->title,
                'order' => (int) $section->order,
                'lessons' => $section->lessons->map(fn ($lesson) => [
                    'id' => $lesson->id,
                    'original_lesson_id' => $lesson->original_lesson_id,
                    'title' => $lesson->title,
                    'type' => $lesson->type,
                    'duration' => $lesson->duration,
                    'order' => (int) $lesson->order,
                ])->values(),
            ])->values(),
        ];
    }
}
