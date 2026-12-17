<?php

namespace App\Http\Requests\Instructor\ResourcesFiles;

use Illuminate\Foundation\Http\FormRequest;

class ResourcesFilesRequest extends FormRequest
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
