<?php

namespace App\Services\Student;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class Judge0Client
{
    // Only the local CE installation (or a loopback tunnel to it) is supported.
    private function request(string $method, string $path, array $options = []): array
    {
        $port = (int) config('services.judge0.port');
        $key = config('services.judge0.token');
        if (! is_string($key) || blank($key) || $port < 1 || $port > 65535) {
            throw new GradingUnavailable('judge_not_configured');
        }
        try {
            $response = Http::acceptJson()->withoutRedirecting()->withOptions(['proxy' => ''])
                ->withHeaders(['X-Auth-Token' => $key])->connectTimeout(2)->timeout(8)
                ->send($method, "http://127.0.0.1:$port/$path", $options);
        } catch (ConnectionException) {
            throw new GradingUnavailable('judge_offline', true);
        }

        if (! $response->successful() || ! is_array($response->json())) {
            throw new GradingUnavailable('judge_unavailable', $response->serverError() || $response->status() === 429);
        }

        return $response->json();
    }

    public function check(): void
    {
        $config = $this->request('GET', 'config_info');
        if (($config['enable_network'] ?? null) !== false || ($config['allow_enable_network'] ?? null) !== false
            || ($config['enable_batched_submissions'] ?? null) !== true || ($config['max_submission_batch_size'] ?? 0) < 4) {
            throw new GradingUnavailable('judge_configuration');
        }
    }

    public function submit(string $language, string $reference, string $solution, array $tests): array
    {
        $id = match (strtolower(trim($language))) {
            'python', 'python3', 'python 3', 'py' => 71,
            'javascript', 'js', 'node', 'node.js' => 63,
            'typescript', 'ts' => 74,
            'java' => 62,
            'php' => 68,
            'c' => 50,
            'cpp', 'c++' => 54,
            'c#', 'csharp' => 51,
            'go', 'golang' => 60,
            'ruby' => 72,
            'rust' => 73,
            default => throw new GradingUnavailable('unsupported_language'),
        };
        $this->check();
        $batch = [];
        foreach ([$reference, $solution] as $source) {
            foreach ($tests as $test) {
                $batch[] = [
                    'language_id' => $id, 'source_code' => base64_encode($source),
                    'stdin' => base64_encode($test['stdin']), 'enable_network' => false,
                    'cpu_time_limit' => 2, 'wall_time_limit' => 5, 'memory_limit' => 256000,
                    'max_file_size' => 64, 'max_processes_and_or_threads' => 32,
                ];
            }
        }
        $rows = $this->request('POST', 'submissions/batch?base64_encoded=true', ['json' => ['submissions' => $batch]]);
        $tokens = array_column($rows, 'token');
        if (! array_is_list($rows) || count($rows) !== count($batch) || count($tokens) !== count($batch)
            || array_filter($tokens, fn ($t) => ! is_string($t) || ! preg_match('/^[a-zA-Z0-9-]{1,80}$/D', $t))
            || count(array_unique($tokens)) !== count($batch)) {
            throw new GradingUnavailable('judge_invalid_response');
        }

        return $tokens;
    }

    // Correlate by token, never by the order in which the workers finish.
    public function results(array $tokens): ?array
    {
        $data = $this->request('GET', 'submissions/batch', ['query' => [
            'tokens' => implode(',', $tokens), 'fields' => 'token,status_id,stdout', 'base64_encoded' => 'true',
        ]]);
        $rows = $data['submissions'] ?? [];
        if (! is_array($rows) || count($rows) !== count($tokens)) {
            throw new GradingUnavailable('judge_invalid_response');
        }
        $indexed = [];
        foreach ($rows as $row) {
            $token = $row['token'] ?? null;
            $status = $row['status_id'] ?? null;
            if (! in_array($token, $tokens, true) || isset($indexed[$token]) || ! is_int($status)) {
                throw new GradingUnavailable('judge_invalid_response');
            }
            if (in_array($status, [1, 2], true)) {
                return null;
            }
            if ($status < 3 || $status > 12) {
                throw new GradingUnavailable('judge_internal_error');
            }
            $encoded = $row['stdout'] ?? '';
            if (! is_string($encoded) || ($output = base64_decode($encoded, true)) === false) {
                throw new GradingUnavailable('judge_invalid_response');
            }
            $indexed[$token] = ['status' => $status, 'output' => $output];
        }

        return array_map(fn ($token) => $indexed[$token], $tokens);
    }
}
