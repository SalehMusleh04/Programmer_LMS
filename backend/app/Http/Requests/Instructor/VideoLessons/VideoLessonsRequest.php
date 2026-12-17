<?php

namespace App\Http\Requests\Instructor\VideoLessons;

use Illuminate\Foundation\Http\FormRequest;

class VideoLessonsRequest extends FormRequest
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
