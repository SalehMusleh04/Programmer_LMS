<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'target' => ['nullable', Rule::in(['course', 'instructor'])],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'visibility' => ['nullable', Rule::in(['visible', 'hidden'])],
            'status' => ['nullable', Rule::in(['pending', 'analyzing', 'clear', 'flagged', 'failed'])],
            'queue' => ['nullable', Rule::in(['awaiting', 'human', 'hidden_human'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'highest', 'lowest'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
