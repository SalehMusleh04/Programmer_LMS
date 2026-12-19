<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\GeminiConnectionRequest;
use App\Http\Requests\Admin\ModerationPromptTestRequest;
use App\Http\Requests\Admin\ReviewModerationSettingsRequest;
use App\Services\Admin\AdminAiSettings;
use App\Services\Admin\AdminAiUsage;
use App\Services\Admin\AdminGeminiClient;
use App\Services\Admin\AdminGeminiModels;
use App\Services\Admin\ReviewModeration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AdminAiController
{
    public function __construct(private readonly AdminAiSettings $settings, private readonly AdminGeminiClient $gemini,
        private readonly AdminGeminiModels $catalog) {}

    public function connection()
    {
        $key = $this->settings->connection()['api_key'] ?? null;
        $status = !$key ? 'not_configured' : (Cache::get('admin-ai:connection:'.hash('sha256', $key)) ?? 'untested');

        return $this->data(['has_key' => (bool) $key, 'status' => $status]);
    }

    public function saveConnection(GeminiConnectionRequest $request)
    {
        $this->settings->saveConnection($request->validated('api_key'));

        return $this->connection();
    }

    public function testConnection(GeminiConnectionRequest $request)
    {
        $stored = $this->settings->connection()['api_key'] ?? '';
        $key = $request->validated('api_key') ?? $stored;
        $result = $this->provider(fn () => ['status' => 'connected',
            'available_models' => $this->gemini->discover($key, 'test_connection')]);
        if ($key !== '' && hash_equals($stored, $key)) {
            Cache::put('admin-ai:connection:'.hash('sha256', $key), $result->isSuccessful() ? 'connected' : 'connection_error', now()->addHours(12));
        }

        return $result;
    }

    public function models()
    {
        return $this->provider(function () {
            $key = $this->settings->connection()['api_key'] ?? '';
            $available = $this->catalog->available($key);
            if (!hash_equals($key, $this->settings->connection()['api_key'] ?? '')) {
                throw new \DomainException('settings_changed');
            }

            return $this->catalog->options($available, $this->settings->moderation());
        });
    }

    public function moderation()
    {
        return $this->data([...$this->settings->moderation(), 'cooldown_until' => $this->gemini->cooldown()]);
    }

    public function saveModeration(ReviewModerationSettingsRequest $request)
    {
        $data = $request->validated();
        $data['enabled'] = $request->boolean('enabled');
        $data['instructions'] ??= '';

        return $this->provider(function () use ($data) {
            $current = $this->settings->moderation();
            $available = $current['model'] === $data['model']
                ? [] : $this->catalog->available($this->settings->connection()['api_key'] ?? '');

            return $this->settings->saveModeration($data, $current['revision'], $available);
        });
    }

    public function testPrompt(ModerationPromptTestRequest $request)
    {
        return $this->provider(function () use ($request) {
            $settings = $this->settings->moderation();
            $model = $request->validated('model');
            $result = $this->gemini->generate($this->settings->connection()['api_key'] ?? '', $model,
                $request->validated('comment'), $request->validated('instructions') ?? '', 'test_prompt');
            return [...$result, 'verified' => $this->settings->verifyModel($model, $settings['revision'])];
        });
    }

    public function usage(Request $request, AdminAiUsage $usage, ReviewModeration $moderation)
    {
        $request->validate(['range' => ['nullable', 'in:today,7,30']]);
        $range = $request->input('range', '7');
        $stats = $usage->statistics($range === 'today' ? 1 : (int) $range);
        $stats['overrides'] = $moderation->countOverrides($stats['from']);

        return $this->data($stats);
    }

    private function provider(callable $call)
    {
        try {
            return $this->data($call());
        } catch (\DomainException $exception) {
            $code = $exception->getMessage();
            return response()->json(['code' => $code, 'message' => match ($code) {
                'connection_required' => 'Save a Gemini API key first.',
                'connection_rejected' => 'Gemini rejected the connection.',
                'model_unavailable' => 'The selected model is unavailable.',
                'quota_limited' => 'Gemini quota is temporarily limited.',
                'invalid_response' => 'Gemini returned an invalid result.',
                'inconsistent_decision' => 'Gemini returned a decision that conflicts with the moderation policy.',
                'settings_changed' => 'The Gemini settings changed. Reload the settings and try again.',
                default => 'Gemini is currently unavailable.',
            }], $code === 'quota_limited' ? 429 : 422)->header('Cache-Control', 'private, no-store');
        }
    }

    private function data(array $data)
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
