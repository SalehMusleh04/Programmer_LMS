<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\Cache;

class AdminGeminiModels
{
    public const DEFAULT_MODEL = 'gemini-3.5-flash-lite';

    // Reviewed against the official model cards (text input/output and structured
    // outputs) and standard text free-tier pricing. Catalog membership alone
    // establishes neither structured-output support nor project quota.
    // https://aistudio.google.com/docs/pricing
    public const COMPATIBLE = [
        self::DEFAULT_MODEL => 'Gemini 3.5 Flash-Lite',
        'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite',
        'gemini-3.6-flash' => 'Gemini 3.6 Flash',
        'gemini-3.8-flash' => 'Gemini 3.8 Flash',
    ];

    public function __construct(private readonly AdminGeminiClient $client) {}

    public function available(string $key): array
    {
        return $key === '' ? [] : Cache::remember('admin-ai:models:v2:'.hash('sha256', $key), 600,
            fn () => $this->client->discover($key, 'model_discovery'));
    }

    public function options(array $available, array $settings): array
    {
        $options = [];
        foreach (self::COMPATIBLE as $id => $name) {
            $options[] = ['id' => $id, 'display_name' => $name, 'free_tier_documented' => true,
                'available' => in_array($id, $available, true),
                'verified' => $settings['model'] === $id && $settings['verified_model'] === $id];
        }

        return $options;
    }
}
