<?php
namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class GeminiConnectionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['api_key' => [$this->isMethod('put') ? 'required' : 'nullable', 'string', 'regex:/^[a-zA-Z0-9_.-]{15,200}$/D']];
    }
}
