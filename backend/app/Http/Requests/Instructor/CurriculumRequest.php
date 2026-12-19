<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class CurriculumRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isInstructor() && $this->user()->status === 'active';
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'type' => [$this->route('lesson') || ($this->route('section') && $this->isMethod('post')) ? 'required' : 'sometimes', 'in:video,reading'],
            'video_url' => ['nullable', 'url', 'max:2048'],
            'content' => ['nullable', 'string'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'section_ids' => ['sometimes', 'array'],
            'section_ids.*' => ['integer', 'distinct'],
            'lesson_ids' => ['sometimes', 'array'],
            'lesson_ids.*' => ['integer', 'distinct'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('video_url')) return;
        $url = trim((string) $this->input('video_url')); $parts = parse_url($url); $host = strtolower($parts['host'] ?? ''); $id = null;
        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) $id = trim($parts['path'] ?? '', '/');
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) { parse_str($parts['query'] ?? '', $query); $id = $query['v'] ?? null; if (! $id && Str::startsWith($parts['path'] ?? '', ['/embed/', '/shorts/'])) $id = last(explode('/', trim($parts['path'], '/'))); }
        $this->merge(['video_url' => $id && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? "https://www.youtube.com/watch?v={$id}" : $url]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->filled('video_url') && ! self::youtubeId($this->input('video_url'))) $validator->errors()->add('video_url', 'Enter a valid YouTube watch, share, embed, or shorts URL.');
            if ($this->input('type') === 'video' && ! $this->filled('video_url')) $validator->errors()->add('video_url', 'A YouTube URL is required for video lessons.');
            if ($this->input('type') === 'reading' && ! $this->filled('content')) $validator->errors()->add('content', 'Reading lessons must include reading content.');
        });
    }

    public static function youtubeId(?string $url): ?string
    {
        if (! $url) return null; $parts = parse_url($url); $host = strtolower($parts['host'] ?? ''); parse_str($parts['query'] ?? '', $query);
        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) $id = trim($parts['path'] ?? '', '/');
        elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            $id = $query['v'] ?? null;
            if (! $id && preg_match('~^/(?:embed|shorts|live)/([^/?]+)~', $parts['path'] ?? '', $match)) $id = $match[1];
        } else return null;
        return $id && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }
}
