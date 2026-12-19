<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class QuizReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isInstructor() && $this->user()->status === 'active';
    }

    public function rules(): array
    {
        $rules = ['version' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D']];
        if (! $this->isMethod('patch')) {
            return $rules;
        }

        return $rules + [
            'instructor_feedback' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'confirm_published' => ['sometimes', 'boolean:strict'],
            'questions' => ['sometimes', 'required', 'array', 'list', 'max:100'],
            'questions.*' => ['required', 'array:question_id,override_marks,instructor_feedback'],
            'questions.*.question_id' => ['required', 'integer:strict', 'min:1', 'distinct:strict'],
            'questions.*.override_marks' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'between:0,999999.99'],
            'questions.*.instructor_feedback' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $input = $validator->getData();
            $allowed = $this->isMethod('patch')
                ? ['version', 'instructor_feedback', 'confirm_published', 'questions'] : ['version'];
            if (array_diff(array_keys($input), $allowed)) {
                $validator->errors()->add('review', 'Unexpected review fields.');
            }
            if (! $this->isMethod('patch') || $validator->errors()->isNotEmpty()) {
                return;
            }
            if (! array_key_exists('instructor_feedback', $input) && ! isset($input['questions'])) {
                $validator->errors()->add('review', 'Include feedback or a question change.');
            }
            foreach ($input['questions'] ?? [] as $i => $question) {
                if (! array_key_exists('override_marks', $question) && ! array_key_exists('instructor_feedback', $question)) {
                    $validator->errors()->add("questions.$i", 'Include a mark or feedback.');
                }
            }
        }];
    }
}
