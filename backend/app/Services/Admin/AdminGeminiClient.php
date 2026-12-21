<?php

namespace App\Services\Admin;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AdminGeminiClient
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models';

    public function __construct(private readonly AdminAiUsage $usage, private readonly ReviewModerationPrompt $prompt) {}

    public function generate(string $key, string $model, string $comment, string $instructions, string $operation, ?string $attemptId = null): array
    {
        if (!isset(AdminGeminiModels::COMPATIBLE[$model])) {
            throw new \DomainException('model_unavailable');
        }
        if ($key !== '') {
            $comment = str_replace($key, '[credential removed]', $comment);
            $instructions = str_replace($key, '[credential removed]', $instructions);
        }
        return $this->request($key, $operation, $model, $attemptId,
            fn ($http) => $http->post(self::URL.'/'.$model.':generateContent', $this->prompt->payload($comment, $instructions)),
            fn ($data) => $this->prompt->validate($data));
    }

    public function generateInsights(string $key, string $model, string $operation, array $payload, callable $validate): array
    {
        if (!isset(AdminGeminiModels::COMPATIBLE[$model])) {
            throw new \DomainException('model_unavailable');
        }

        return $this->request($key, $operation, $model, null,
            fn ($http) => $http->post(self::URL.'/'.$model.':generateContent', $payload), $validate, 'dashboard_insights');
    }
    public function discover(string $key, string $operation): array
    {
        $available = [];
        $seen = [];
        $token = null;
        for ($page = 0; $page < 20; $page++) {
            $query = ['pageSize' => 1000];
            if ($token !== null) {
                $query['pageToken'] = $token;
            }
            [$ids, $token] = $this->request($key, $operation, null, null,
                fn ($http) => $http->get(self::URL, $query),
                function (array $data) use ($seen) {
                    if ($data !== [] && !array_key_exists('models', $data) && !array_key_exists('nextPageToken', $data)) {
                        throw new \DomainException('invalid_response');
                    }
                    $data += ['models' => [], 'nextPageToken' => ''];
                    $models = $data['models'];
                    $next = $data['nextPageToken'];
                    if (!is_array($models) || !array_is_list($models) || !is_string($next)
                        || strlen($next) > 4096 || ($next !== '' && isset($seen[$next]))) {
                        throw new \DomainException('invalid_response');
                    }
                    $ids = [];
                    foreach ($models as $item) {
                        $name = $item['name'] ?? null;
                        $methods = $item['supportedGenerationMethods'] ?? [];
                        if (is_string($name) && str_starts_with($name, 'models/') && is_array($methods)
                            && in_array('generateContent', $methods, true)) {
                            $id = substr($name, strlen('models/'));
                            if (isset(AdminGeminiModels::COMPATIBLE[$id])) {
                                $ids[] = $id;
                            }
                        }
                    }

                    return [$ids, $next];
                });
            $available = array_values(array_unique([...$available, ...$ids]));
            if ($token === '') {
                return $available;
            }
            $seen[$token] = true;
        }

        throw new \DomainException('invalid_response');
    }

    public function cooldown(): ?string
    {
        return Cache::get('admin-ai:cooldown');
    }

    private function request(string $key, string $operation, ?string $model, ?string $attemptId, callable $send, callable $validate, ?string $feature = null): array
    {
        if ($key === '') {
            throw new \DomainException('connection_required');
        }

        $entry = [
            'attempt_id' => $attemptId ?? (string) Str::uuid(),
            'feature' => $feature ?? (in_array($operation, ['moderation', 'test_prompt'], true) ? 'review_moderation' : 'gemini_connection'),
            'provider' => 'gemini', 'measurement' => 'application',
            'operation' => $operation, 'model' => $model, 'started_at' => now('UTC')->toIso8601String(),
        ];
        $this->recordUsage($entry + ['outcome' => 'unresolved']);
        $started = hrtime(true);
        $response = null;
        $responseMs = null;

        $error = null;
        try {
            $response = $send(Http::acceptJson()->withHeaders(['x-goog-api-key' => $key])
                ->withoutRedirecting()->connectTimeout(5)->timeout(25));
            $responseMs = round((hrtime(true) - $started) / 1e6, 2);
            if ($response->status() === 429) {
                $retry = $response->header('Retry-After');
                $seconds = ctype_digit($retry) ? (int) $retry : 0;
                if (!$seconds && $retry !== '') {
                    $seconds = max(0, (strtotime($retry) ?: 0) - time());
                }
                $until = now('UTC')->addSeconds(min(86400, max(60, $seconds ?: 300)));
                Cache::put('admin-ai:cooldown', $until->toIso8601String(), $until);
                throw new \DomainException('quota_limited');
            }
            if (!$response->successful()) {
                throw new \DomainException(match ($response->status()) {
                    401, 403 => 'connection_rejected',
                    404 => 'model_unavailable',
                    default => 'provider_error',
                });
            }
            $data = $response->json();
            if (!is_array($data)) {
                throw new \DomainException('invalid_response');
            }

            return $validate($data);
        } catch (ConnectionException) {
            $responseMs = round((hrtime(true) - $started) / 1e6, 2);
            $error = 'transport_error';
            throw new \DomainException($error);
        } catch (\DomainException $exception) {
            $error = $exception->getMessage();
            throw $exception;
        } catch (\Throwable) {
            $error = 'request_error';
            throw new \DomainException($error);
        } finally {
            $metrics = [];
            try {
                if ($response || $error === 'transport_error') {
                    $metrics = $this->usage->httpMetrics($response);
                }
            } catch (\Throwable) {
                // Provider processing remains independent of telemetry.
            }
            $this->recordUsage($entry + ['finished_at' => now('UTC')->toIso8601String(),
                'outcome' => $error ? 'failed' : 'success', 'error_category' => $error,
                'response_ms' => $responseMs] + $metrics);
        }
    }

    private function recordUsage(array $entry): void
    {
        try {
            $this->usage->record($entry);
        } catch (\Throwable) {
            // Logging failures must not change moderation behavior.
        }
    }
}
