<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use App\Http\Requests\Instructor\CurriculumRequest;

class CourseDetailsPricingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isInstructor() && $this->user()->status === 'active';
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['nullable', 'string'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'thumbnail' => ['prohibited'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'level' => ['nullable', 'in:beginner,intermediate,advanced'],
            'sections' => $this->isMethod('post') ? ['sometimes', 'array', 'max:100'] : ['prohibited'],
            'sections.*' => ['array'],
            'sections.*.title' => ['required', 'string', 'min:2', 'max:160'],
            'sections.*.lessons' => ['sometimes', 'array', 'max:200'],
            'sections.*.lessons.*' => ['array'],
            'sections.*.lessons.*.title' => ['required', 'string', 'min:2', 'max:160'],
            'sections.*.lessons.*.type' => ['required', 'in:video,reading'],
            'sections.*.lessons.*.video_url' => ['nullable', 'url', 'max:2048'],
            'sections.*.lessons.*.content' => ['nullable', 'string'],
            'sections.*.lessons.*.duration' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $sections = $this->input('sections');
        if (! is_array($sections)) return;

        foreach ($sections as $sectionIndex => $section) {
            if (! is_array($section) || ! is_array($section['lessons'] ?? [])) continue;
            foreach (($section['lessons'] ?? []) as $lessonIndex => $lesson) {
                if (! is_array($lesson)) continue;
                if (($lesson['type'] ?? null) !== 'video' || empty($lesson['video_url'])) continue;
                $id = CurriculumRequest::youtubeId(trim((string) $lesson['video_url']));
                if ($id) $sections[$sectionIndex]['lessons'][$lessonIndex]['video_url'] = "https://www.youtube.com/watch?v={$id}";
            }
        }

        $this->merge(['sections' => $sections]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $sections = $this->input('sections', []);
            if (! is_array($sections)) return;
            foreach ($sections as $sectionIndex => $section) {
                if (! is_array($section) || ! is_array($section['lessons'] ?? [])) continue;
                foreach (($section['lessons'] ?? []) as $lessonIndex => $lesson) {
                    if (! is_array($lesson)) continue;
                    $base = "sections.{$sectionIndex}.lessons.{$lessonIndex}";
                    if (($lesson['type'] ?? null) === 'video') {
                        if (empty($lesson['video_url'])) {
                            $validator->errors()->add("{$base}.video_url", 'A YouTube URL is required for video lessons.');
                        } elseif (! CurriculumRequest::youtubeId($lesson['video_url'])) {
                            $validator->errors()->add("{$base}.video_url", 'Enter a valid YouTube watch, share, embed, or Shorts URL.');
                        }
                    }
                    if (($lesson['type'] ?? null) === 'reading' && empty(trim((string) ($lesson['content'] ?? '')))) {
                        $validator->errors()->add("{$base}.content", 'Reading lessons must include reading content.');
                    }
                }
            }
        });
    }
}
