<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;

class SubmitForApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $this->user()?->isInstructor()
            && $this->user()->status === 'active'
            && $course
            && $course->instructor_id === $this->user()->id;
    }

    public function rules(): array
    {
        return [];
    }
}
