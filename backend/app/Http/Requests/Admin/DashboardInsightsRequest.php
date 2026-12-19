<?php

namespace App\Http\Requests\Admin;

use App\Services\Admin\AdminGeminiModels;
use Illuminate\Validation\Rule;

class DashboardInsightsRequest extends DashboardRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'reset' => ['sometimes', 'boolean'],
            'enabled' => [Rule::requiredIf($this->isMethod('PUT') && !$this->boolean('reset')), 'boolean'],
            'model' => [Rule::requiredIf($this->isMethod('PUT') && !$this->boolean('reset')), Rule::in(array_keys(AdminGeminiModels::COMPATIBLE))],
            'prompt' => [Rule::requiredIf($this->isMethod('PUT') && !$this->boolean('reset')), 'string', 'max:3000'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
