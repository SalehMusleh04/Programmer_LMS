<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstructorApplicationIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin'
            && $this->user()?->status === 'active';
    }

    public function rules(): array
    {
        return [
            'search' => [
                'nullable',
                'string',
                'max:255',
            ],

            'status' => [
                'nullable',
                Rule::in(['pending', 'approved', 'rejected']),
            ],

            'specialization' => [
                'nullable',
                'string',
                'max:255',
            ],

            'submitted_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'submitted_to' => [
                'nullable',
                'date_format:Y-m-d',
                Rule::when(
                    $this->filled('submitted_from'),
                    ['after_or_equal:submitted_from']
                ),
            ],

            'page' => [
                'sometimes',
                'integer',
                'min:1',
            ],

            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
        ];
    }
}
