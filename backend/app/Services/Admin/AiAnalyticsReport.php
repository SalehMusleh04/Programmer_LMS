<?php

namespace App\Services\Admin;

use Illuminate\Support\Carbon;

class AiAnalyticsReport
{
    public function get(array $filters): array
    {
        $today = Carbon::today('UTC');
        $from = isset($filters['from']) ? Carbon::parse($filters['from'], 'UTC') : $today->copy()->subDays(29);
        $to = isset($filters['to']) ? Carbon::parse($filters['to'], 'UTC') : $today;
        $until = $to->copy()->addDay();
        $oldest = $today->copy()->subDays(89);
        $incomplete = $from->lt($oldest);
        $attempts = [];
        for ($day = $from->max($oldest)->copy(); $day->lte($today) && $day->lte($until); $day->addDay()) {
            $name = AdminAiUsage::logPath('admin-ai-usage-'.$day->toDateString().'.log');
            if (!is_file($name)) {
                continue;
            }
            $file = @fopen($name, 'rb');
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
                    $feature = $row['feature'] ?? '';
                    $operation = $row['operation'] ?? '';
                    $id = $row['attempt_id'] ?? null;
                    $started = $row['started_at'] ?? null;
                    if (!in_array($feature, ['review_moderation', 'gemini_connection', 'instructor_quiz_blueprint', 'student_quiz_generation', 'dashboard_insights'], true)
                        || !in_array($operation, ['moderation', 'test_prompt', 'test_connection', 'model_discovery', 'generate', 'refresh', 'models', 'connection_test'], true)
                        || !is_string($id) || !is_string($started)
                        || (!empty($filters['feature']) && $filters['feature'] !== $feature)
                        || (!empty($filters['operation']) && $filters['operation'] !== $operation)) {
                        continue;
                    }
                    try {
                        $date = Carbon::parse($started, 'UTC')->utc();
                    } catch (\Exception) {
                        $incomplete = true;
                        continue;
                    }
                    if ($date->lt($from) || $date->gte($until)) {
                        continue;
                    }
                    if (isset($attempts[$id]) && ($attempts[$id]['outcome'] ?? 'unresolved') !== 'unresolved') {
                        continue;
                    }
                    $attempts[$id] = $row + ['date' => $date];
                }
            } finally {
                fclose($file);
            }
        }

        $groups = [];
        $features = [];
        $errors = [];
        $totals = ['successful' => 0, 'failed' => 0, 'unresolved' => 0, 'unknown' => 0];
        foreach ($attempts as $entry) {
            $date = $entry['date'];
            $period = match ($filters['group_by'] ?? 'day') {
                'week' => $date->copy()->startOfWeek()->toDateString(),
                'month' => $date->copy()->startOfMonth()->toDateString(),
                default => $date->toDateString(),
            };
            $feature = $entry['feature'];
            $key = $period.'-'.$feature;
            $group = $groups[$key] ?? ['id' => $key, 'period' => $period, 'feature' => $feature, 'requests' => 0, ...array_fill_keys(array_keys($totals), 0)];
            $outcome = match ($entry['http_outcome'] ?? null) {
                '2xx' => 'successful',
                '3xx', '4xx', '5xx', 'connection_failed' => 'failed',
                default => ($entry['outcome'] ?? null) === 'unresolved' ? 'unresolved' : 'unknown',
            };
            $group[$outcome]++;
            $group['requests']++;
            $groups[$key] = $group;
            $features[$feature] = ($features[$feature] ?? 0) + 1;
            $totals[$outcome]++;
            if ($outcome === 'failed' && is_string($entry['error_category'] ?? null)
                && preg_match('/^[a-z_]{1,50}$/D', $entry['error_category'])) {
                $category = $entry['error_category'];
                $errors[$category] = ($errors[$category] ?? 0) + 1;
            }
        }

        $rows = collect($groups)->sortByDesc('period')->values()->map(fn ($row) => $row + [
            'http_success_rate' => $this->rate($row['successful'], $row['failed']),
        ]);

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'kpis' => $totals + ['requests' => count($attempts), 'active_features' => count($features),
                'http_success_rate' => $this->rate($totals['successful'], $totals['failed'])],
            'features' => $features, 'errors' => $errors, 'incomplete' => $incomplete, 'rows' => $rows,
        ];
    }

    private function rate(int $success, int $failed): ?float
    {
        return $success + $failed > 0 ? round(100 * $success / ($success + $failed), 1) : null;
    }
}
