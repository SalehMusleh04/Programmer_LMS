<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;

class CourseDetailsPricingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isInstructor() && $this->user()->status === 'active';
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'thumbnail' => ['nullable', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'level' => ['required', 'in:beginner,intermediate,advanced'],
        ];
    }
}
