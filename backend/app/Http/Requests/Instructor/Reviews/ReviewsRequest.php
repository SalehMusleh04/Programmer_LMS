<?php

namespace App\Http\Requests\Instructor\Reviews;

use Illuminate\Foundation\Http\FormRequest;

class ReviewsRequest extends FormRequest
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
