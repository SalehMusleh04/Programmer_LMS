<?php

namespace App\Services\Admin;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Monolog\Formatter\JsonFormatter;

class AdminAiUsage
{
    public static function logPath(string $filename): string
    {
        $storage = app()->storagePath();
        $directory = app()->environment('testing') && realpath($storage) === realpath(base_path('storage'))
            ? 'logs/testing'
            : 'logs';

        return storage_path($directory.'/'.$filename);
    }
    public function record(array $fields): void
    {
        $channel = Log::build([
            'name' => 'admin-ai-usage',
            'driver' => 'daily',
            'path' => self::logPath('admin-ai-usage.log'),
            'locking' => true,
            'permission' => 0600,
            'days' => 90,
        ]);
        $channel->getLogger()->getHandlers()[0]->setFormatter(new JsonFormatter());
        $channel->info('attempt', $fields);
    }

    public function httpMetrics(?Response $response): array
    {
        $status = $response?->status();
        $input = $response?->json('usageMetadata.promptTokenCount');
        $output = $response?->json('usageMetadata.candidatesTokenCount');

        return [
            'http_status' => $status,
            'http_outcome' => $status === null ? 'connection_failed' : intdiv($status, 100).'xx',
            'error_category' => match (true) {
                $status === null => 'transport_error',
                $status === 429 => 'quota_limited',
                $status === 401 || $status === 403 => 'connection_rejected',
                $status >= 400 => 'provider_error',
                $status >= 300 => 'unexpected_redirect',
                default => null,
            },
            'input_tokens' => is_int($input) && $input >= 0 ? $input : null,
            'output_tokens' => is_int($output) && $output >= 0 ? $output : null,
        ];
    }
    public function statistics(int $days): array
    {
        $first = now('UTC')->startOfDay()->subDays($days - 1);
        $attempts = [];
        $incomplete = false;
        // The final record may fall on the UTC day after its start.
        for ($day = $first->copy(); $day->lte(now('UTC')); $day->addDay()) {
            $path = self::logPath('admin-ai-usage-'.$day->format('Y-m-d').'.log');
            if (!is_file($path)) {
                continue;
            }
            $file = @fopen($path, 'rb');
            if (!$file) {
                $incomplete = true;
                continue;
            }
            try {
                if (!flock($file, LOCK_SH)) {
                    $incomplete = true;
                    continue;
                }
                while (($line = fgets($file)) !== false) {
                    $row = json_decode($line, true)['context'] ?? null;
                    if (!is_array($row)) {
                        $incomplete = true;
                        continue;
                    }
                    if (($row['feature'] ?? null) !== 'review_moderation' ||
                        !in_array($row['operation'] ?? null, ['moderation', 'test_prompt'], true) ||
                        !is_string($row['attempt_id'] ?? null) || !is_string($row['started_at'] ?? null)) {
                        continue;
                    }
                    try {
                        $started = Carbon::parse($row['started_at'], 'UTC');
                    } catch (\Exception) {
                        $incomplete = true;
                        continue;
                    }
                    if ($started->lt($first)) {
                        continue;
                    }
                    $id = $row['attempt_id'];
                    if (!isset($attempts[$id]) || $attempts[$id] === 'unresolved') {
                        $attempts[$id] = match ($row['outcome'] ?? null) {
                            'success' => 'success', 'failed' => 'failed', default => 'unresolved',
                        };
                    }
                }
            } finally {
                fclose($file);
            }
        }

        $counts = array_count_values($attempts);
        $success = $counts['success'] ?? 0;
        $failed = $counts['failed'] ?? 0;
        $unresolved = $counts['unresolved'] ?? 0;

        return ['successful' => $success, 'failed' => $failed, 'unresolved' => $unresolved,
            'total' => count($attempts), 'incomplete' => $incomplete,
            'success_rate' => $success + $failed > 0 ? round(100 * $success / ($success + $failed), 1) : null,
            'from' => $first];
    }

    public function prune(): void
    {
        $oldest = now('UTC')->subDays(89)->format('Y-m-d');
        foreach (glob(self::logPath('admin-ai-usage-????-??-??.log')) ?: [] as $file) {
            if (preg_match('/^admin-ai-usage-(\d{4}-\d{2}-\d{2})\.log$/D', basename($file), $match) && $match[1] < $oldest) {
                @unlink($file);
            }
        }
    }
}
