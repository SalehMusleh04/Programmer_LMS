<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;

class GeminiService
{
    public function generateJson(string $instruction, array $input, array $schema): array
    {
        $key = config('services.gemini.key');
        $model = config('services.gemini.model');
        $ca = config('services.gemini.ca_bundle');

        if (blank($key) || !preg_match('/^[a-zA-Z0-9._-]+$/D', (string) $model) || ($ca && !is_readable($ca))) {
            $this->fail(503, 'Quiz generation is not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['x-goog-api-key' => $key])
                ->withOptions(['verify' => $ca ?: true])
                ->withoutRedirecting()
                ->connectTimeout(8)->timeout(45)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $instruction]]],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                [
                                    'text' => json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                                ]
                            ]
                        ]
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseJsonSchema' => $schema,
                        'maxOutputTokens' => 16384,
                    ],
                ]);
        } catch (ConnectionException) {
            Log::warning('Gemini connection failed.');
            $this->fail(503, 'Could not reach the generation service. Please try again later.');
        }

        // Never return provider error bodies, prompts or transport exceptions to the client.
        if ($response->status() === 429) {
            $this->fail(429, 'Generation quota reached. Try again later.');
        }
        if (!$response->successful()) {
            Log::warning('Gemini rejected generation.', ['http_status' => $response->status()]);
            if ($response->status() === 400) {
                throw new HttpResponseException(response()->json([
                    'message' => 'The generation request was rejected. Please contact support.',
                    'code' => 'provider_rejected',
                ], 502));
            }
            $this->fail(503, 'The generation service is currently unavailable.');
        }

        $candidate = $response->json('candidates.0');
        $text = $candidate['content']['parts'][0]['text'] ?? null;
        if (($candidate['finishReason'] ?? null) !== 'STOP' || !is_string($text)) {
            $this->fail(502, 'The model did not return a complete response.');
        }

        try {
            $result = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->fail(502, 'The model returned invalid JSON.');
        }

        if (!is_array($result)) {
            $this->fail(502, 'Unexpected generation response.');
        }

        return $result;
    }

    private function fail(int $status, string $message): never
    {
        throw new HttpResponseException(response()->json(['message' => $message], $status));
    }
}
