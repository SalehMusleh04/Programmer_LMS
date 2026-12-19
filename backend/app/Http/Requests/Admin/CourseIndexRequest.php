<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:published,draft,archived'],
            'level' => ['nullable', 'in:beginner,intermediate,advanced'],
            'min_price' => ['nullable', 'numeric', 'between:0,999999.99'],
            'max_price' => ['nullable', 'numeric', 'between:0,999999.99', Rule::when($this->filled('min_price'), ['gte:min_price'])],
            'min_rating' => ['nullable', 'numeric', 'between:1,5'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('created_from'), ['after_or_equal:created_from'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
