<?php

namespace App\Http\Requests\Instructor\Earnings;

use Illuminate\Foundation\Http\FormRequest;

class EarningsRequest extends FormRequest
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
