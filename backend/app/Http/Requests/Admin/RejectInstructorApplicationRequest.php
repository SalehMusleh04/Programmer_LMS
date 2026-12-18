<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RejectInstructorApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin'
            && $this->user()?->status === 'active';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('admin_note'))) {
            $this->merge([
                'admin_note' => trim($this->input('admin_note')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'admin_note' => [
                'required',
                'string',
                'max:2000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'admin_note.required' => 'A rejection reason is required.',
            'admin_note.max' => 'The rejection reason must not exceed 2000 characters.',
        ];
    }
}
