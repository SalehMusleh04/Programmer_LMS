<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class DashboardRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'from' => ['required_with:to', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency' => ['nullable', 'regex:/^[a-zA-Z]{3}$/D'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isEmpty() && $this->filled(['from', 'to'])
                && strtotime($this->input('to').' UTC') - strtotime($this->input('from').' UTC') > 365 * 86400) {
                $validator->errors()->add('to', 'Choose a date range of up to 366 days.');
            }
        });
    }
}
