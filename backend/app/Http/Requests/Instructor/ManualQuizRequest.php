<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ManualQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isInstructor() && $this->user()->status === 'active';
    }

    public function rules(): array
    {
        $date = ['nullable', 'date', 'after:1970-01-01', 'before:2038-01-19'];

        return [
            'title' => ['required', 'string', 'max:255'],
            'course_id' => ['required', 'integer', 'min:1'],
            'quizzable_type' => ['required', 'in:course,section,lesson'],
            'quizzable_id' => ['required', 'integer', 'min:1'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'pass_score' => ['required', 'integer', 'between:0,100'],
            'duration_minutes' => ['required', 'integer', 'between:1,1440'],
            'max_attempts' => ['required', 'integer', 'between:1,100'],
            'total_marks' => ['required', 'integer', 'between:1,999999'],
            'available_from' => $date,
            'available_until' => $this->filled('available_from') ? [...$date, 'after:available_from'] : $date,
            'questions' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'questions.*' => ['required', 'array:question_text,type,explanation,options,correct_option'],
            'questions.*.question_text' => ['required', 'string', 'max:10000'],
            'questions.*.type' => ['required', 'in:mcq,true_false'],
            'questions.*.explanation' => ['nullable', 'string', 'max:5000'],
            'questions.*.options' => ['required', 'array', 'list', 'min:2', 'max:4'],
            'questions.*.options.*' => ['required', 'array:option_text'],
            'questions.*.options.*.option_text' => ['required', 'string', 'max:255'],
            'questions.*.correct_option' => ['required', 'integer', 'min:0', 'max:3'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->input('questions', []) as $index => $question) {
                $options = $question['options'] ?? [];
                if (count($options) < 2 || (int) ($question['correct_option'] ?? -1) >= count($options)) {
                    $validator->errors()->add("questions.$index.correct_option", 'Choose one of the available options.');
                }
                if (($question['type'] ?? null) === 'true_false' && count($options) !== 2) {
                    $validator->errors()->add("questions.$index.options", 'True/False questions require exactly two options.');
                }
            }
        }];
    }
}
