<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin'
            && $this->user()?->status === 'active';
    }

    public function rules(): array
    {
        $role = $this->route('account_role');

        return [
            'search' => ['nullable', 'string', 'max:255'],

            'role' => $role ? ['prohibited'] : [
                'nullable',
                Rule::in(['admin', 'instructor', 'student']),
            ],

            ...match ($role) {
                'instructor' => ['min_rating' => ['nullable', 'numeric', 'between:1,5']],
                'student' => ['min_rating' => ['prohibited']],
                default => [],
            },

            'status' => [
                'nullable',
                Rule::in(['active', 'pending', 'banned']),
            ],

            'registered_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'registered_to' => [
                'nullable',
                'date_format:Y-m-d',
                Rule::when(
                    $this->filled('registered_from'),
                    ['after_or_equal:registered_from']
                ),
            ],

            'page' => ['sometimes', 'integer', 'min:1'],

            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
