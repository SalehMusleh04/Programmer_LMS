<?php

namespace App\Http\Requests\Instructor\CurriculumBuilder;

use Illuminate\Foundation\Http\FormRequest;

class CurriculumBuilderRequest extends FormRequest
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
