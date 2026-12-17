<?php

namespace App\Http\Requests\Instructor\CodingProjects;

use Illuminate\Foundation\Http\FormRequest;

class CodingProjectsRequest extends FormRequest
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
