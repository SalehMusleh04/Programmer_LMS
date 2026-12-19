<?php
namespace App\Http\Requests\Admin;

use App\Services\Admin\AdminGeminiModels;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModerationPromptTestRequest extends FormRequest
{
    public function rules(): array
    {
        return ['comment' => ['required', 'string', 'max:1000'], 'model' => ['required', 'string', Rule::in(array_keys(AdminGeminiModels::COMPATIBLE))],
            'instructions' => ['nullable', 'string', 'max:2000']];
    }
}
