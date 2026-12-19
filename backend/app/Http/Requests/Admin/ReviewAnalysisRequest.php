<?php
namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReviewAnalysisRequest extends FormRequest
{
    public function rules(): array
    {
        return ['operation' => ['required', 'in:analyze,recheck,retry'], 'request_id' => ['required', 'uuid']];
    }
}
