<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstructorProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'instructor';
    }

    public function rules(): array
    {
        return [
            'name'   => ['required', 'string', 'max:255'],
            'phone'  => ['nullable', 'string', 'max:20',
                         Rule::unique('users', 'phone')->ignore($this->user()->id)],
            'bio'    => ['nullable', 'string', 'max:2000'],
            'avatar' => ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],

            'specialization'   => ['required', 'string', 'max:255'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:60'],
            'portfolio_url'    => ['nullable', 'url', 'max:255'],
            'github_url'       => ['nullable', 'url', 'max:255'],
            'cv_file'          => ['sometimes', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
        ];
    }
}