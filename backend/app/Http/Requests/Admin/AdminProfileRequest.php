<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminProfileRequest extends FormRequest
{
    public function rules(): array
    {
        $changingEmail = $this->filled('email') && $this->input('email') !== $this->user()->email;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users')->ignore($this->user()->id)],
            'current_password' => [Rule::requiredIf($changingEmail), 'nullable', 'string', 'current_password'],
            'avatar' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'role' => ['prohibited'],
            'status' => ['prohibited'],
            'created_at' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
        ];
    }
}
