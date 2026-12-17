<?php

namespace App\Http\Requests\Instructor\QA;

use Illuminate\Foundation\Http\FormRequest;

class QARequest extends FormRequest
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
