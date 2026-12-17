<?php

namespace App\Http\Requests\Instructor\AIQuiz;

use Illuminate\Foundation\Http\FormRequest;

class AIQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return false;
    }

    public function rules(): array
    {
        return [];
    }
}
