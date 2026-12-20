<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Storage;

class ResourcesFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isInstructor() && $this->user()->status === 'active'
            && $this->route('course')->instructor_id === $this->user()->id;
    }

    public function rules(): array
    {
        $course = $this->route('course');
        $existing = $this->route('resource');
        $kind = $this->input('kind');
        $file = $kind !== null
            ? $kind === 'file'
            : ($existing ? (bool) $existing->filename : false);
        $fileRequired = $file && (! $existing || ! $existing->storage_key
            || ! Storage::disk('course_materials')->exists($existing->storage_key));
        return [
            'kind' => [$existing ? 'sometimes' : 'required', 'in:file,link'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:4000'],
            'section_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('sections','id')->where('course_id', $course->id)],
            'lesson_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('lessons','id')->where('section_id', $this->input('section_id'))],
            'url' => $file ? ['prohibited'] : ['required', 'url:http,https', 'max:2048'],
            'file' => $file ? ['bail', $fileRequired ? 'required' : 'nullable', 'file', 'max:'.config('filesystems.disks.course_materials.max_kb'),
                function ($attribute, $upload, $fail) {
                    $types = [
                        'pdf' => ['application/pdf'], 'zip' => ['application/zip','application/x-zip-compressed'],
                        'txt' => ['text/plain'], 'py' => ['text/plain','text/x-script.python','text/x-python'],
                        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
                        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
                    ];
                    $name = $upload->getClientOriginalName();
                    if (!preg_match('/^[\pL\pN _()-]+\.[a-z0-9]+$/iu', $name) || mb_strlen($name) > 180
                        || !in_array($upload->getMimeType(), $types[strtolower($upload->getClientOriginalExtension())] ?? [], true)) {
                        $fail('Choose a supported document, ZIP, text or Python file with a simple filename.');
                    }
                }] : ['prohibited'],
        ];
    }
}
