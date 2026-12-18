<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

class QuizAnswersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isStudent() && $this->user()->status === 'active';
    }

    public function validationData(): array
    {
        // Laravel trims input strings by default. Preserve indentation and exact output
        // here, without changing the global middleware for other API routes.
        $body = $this->getContent();
        if ($body === '' && $this->isMethod('post') && ! $this->all()) {
            return [];
        }
        if (! $this->isJson() || strlen($body) > 1024 * 1024) {
            throw ValidationException::withMessages(['answers' => 'Send a JSON object up to 1 MiB.']);
        }
        try {
            $json = json_decode($body, false, 12, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['answers' => 'Invalid JSON.']);
        }
        if (! $json instanceof stdClass || array_diff(array_keys((array) $json), ['answers'])) {
            throw ValidationException::withMessages(['answers' => 'Only the answers field is accepted.']);
        }

        if (! property_exists($json, 'answers')) {
            return [];
        }
        if (! is_array($json->answers) || count($json->answers) > 100) {
            throw ValidationException::withMessages(['answers' => 'Send a list of up to 100 answers.']);
        }

        return ['answers' => array_map(fn ($item) => $item instanceof stdClass ? (array) $item : null, $json->answers)];
    }

    public function rules(): array
    {
        return [
            'answers' => [$this->isMethod('put') ? 'required' : 'sometimes', 'array', 'list'],
            'answers.*' => ['required', 'array:question_id,revision,value'],
            'answers.*.question_id' => ['required', 'integer:strict', 'min:1', 'distinct:strict'],
            'answers.*.revision' => ['required', 'integer:strict', 'min:0'],
            'answers.*.value' => ['present'],
        ];
    }
}
