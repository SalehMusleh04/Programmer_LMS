<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AIQuizRequest extends FormRequest
{
    private const CODE_TYPES = ['predict_output', 'fill_code', 'write_code', 'debug_code', 'arrange_blocks'];

    public function authorize(): bool
    {
        return $this->user()?->isInstructor() && $this->user()->status === 'active';
    }

    public function rules(): array
    {
        $types = ['mcq', 'true_false', ...self::CODE_TYPES];
        // The availability columns use TIMESTAMP on the project's MariaDB 10.4 server.
        $date = ['bail', 'nullable', 'string', 'date', 'after:1970-01-01T00:00:00Z', 'before:2038-01-19T03:14:08Z'];

        return [
            'title' => ['required', 'string', 'max:255'],
            'course_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'quizzable_type' => ['required', 'in:course,section,lesson'],
            'quizzable_id' => ['required', 'integer', 'min:1'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'questions_count' => ['required', 'integer', 'between:1,100'],
            'question_types' => ['required', 'array:'.implode(',', $types)],
            'question_types.*' => ['required', 'integer', 'between:1,100'],
            'total_marks' => ['required', 'integer', 'between:1,999999'],
            'pass_score' => ['required', 'integer', 'between:0,100'],
            'duration_minutes' => ['required', 'integer', 'between:1,1440'],
            'max_attempts' => ['required', 'integer', 'between:1,100'],
            'programming_language' => ['nullable', 'string', 'max:64'],
            'available_from' => $date,
            'available_until' => $this->filled('available_from') ? [...$date, 'after:available_from'] : $date,
            'requires_review' => ['required', 'boolean'],
            'is_published' => ['sometimes', 'boolean'],
            'is_ai_generated' => ['missing'],
            'generation_blueprint' => ['missing'],
            'instructor_id' => ['missing'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $counts = $this->input('question_types');
            if (array_sum($counts) !== $this->integer('questions_count')) {
                $validator->errors()->add('question_types', 'Type counts must add up to the question count.');
            }

            if (array_intersect(array_keys($counts), self::CODE_TYPES) && ! $this->filled('programming_language')) {
                $validator->errors()->add('programming_language', 'Select a language for programming questions.');
            }
        }];
    }
}
