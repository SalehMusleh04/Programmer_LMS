<?php

namespace App\Http\Requests\Instructor\MyCourses;

use Illuminate\Foundation\Http\FormRequest;

class MyCoursesRequest extends FormRequest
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
