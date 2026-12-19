<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EarningsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isInstructor() && $this->user()->status === 'active';
    }

    public function rules(): array
    {
        $instructorId = $this->user()->id;

        return [
            'course_id' => ['sometimes', 'integer', 'min:1', Rule::exists('courses', 'id')->where('instructor_id', $instructorId)],
            'from_date' => ['sometimes', 'date_format:Y-m-d'],
            'to_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'status' => ['sometimes', 'in:paid,pending,failed'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
