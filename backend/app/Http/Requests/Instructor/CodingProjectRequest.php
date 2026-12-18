<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;

class CodingProjectRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->isInstructor() && $this->user()->status === 'active'; }
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:160'], 'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'], 'requirements' => ['nullable', 'string'], 'deliverables' => ['nullable', 'string'],
            'difficulty' => ['nullable', 'in:beginner,intermediate,advanced'], 'estimated_minutes' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'], 'lesson_id' => ['nullable', 'integer', 'exists:lessons,id'],
            'starter_repository_url' => ['nullable', 'url', 'max:2048'], 'reference_urls' => ['nullable', 'array', 'max:10'], 'reference_urls.*' => ['url', 'max:2048'],
        ];
    }
}
