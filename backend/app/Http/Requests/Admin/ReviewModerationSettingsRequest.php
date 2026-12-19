<?php
namespace App\Http\Requests\Admin;

use App\Services\Admin\AdminGeminiModels;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewModerationSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean'], 'mode' => ['required', 'in:manual,assisted,automatic'],
            'model' => ['required', 'string', Rule::in(array_keys(AdminGeminiModels::COMPATIBLE))], 'instructions' => ['nullable', 'string', 'max:2000']];
    }
}
