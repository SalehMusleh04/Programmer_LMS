<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class AnalyticsReportRequest extends DashboardRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'feature' => ['nullable', Rule::in(['review_moderation', 'gemini_connection', 'instructor_quiz_blueprint', 'student_quiz_generation', 'dashboard_insights'])],
            'operation' => ['nullable', 'regex:/^[a-z_]{1,40}$/D'],
            'role' => ['nullable', Rule::in(['student', 'instructor'])],
            'group_by' => ['nullable', Rule::in(['day', 'week', 'month'])],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'instructor_id' => ['nullable', 'integer', 'min:1'],
            'course_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', Rule::in(['name', 'enrollments', 'rating', 'completion', 'revenue', 'sales'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
