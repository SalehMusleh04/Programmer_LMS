<?php

namespace App\Http\Requests\Instructor\CourseDetailsPricing;

use Illuminate\Foundation\Http\FormRequest;

class CourseDetailsPricingRequest extends FormRequest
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
