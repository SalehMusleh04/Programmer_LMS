<?php
namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReviewVisibilityRequest extends FormRequest
{
    public function rules(): array
    {
        return ['is_hidden' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:600'],
            'override' => ['sometimes', 'boolean']];
    }
}
