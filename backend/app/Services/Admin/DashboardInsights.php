<?php

namespace App\Services\Admin;

use App\Models\AdminAiSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DashboardInsights
{
    public function __construct(
        private readonly AdminAiSettings $shared,
        private readonly AdminGeminiClient $gemini,
        private readonly AdminGeminiModels $models,
        private readonly DashboardAnalytics $dashboard,
        private readonly DashboardInsightsPrompt $prompt,
        private readonly PaymentReporting $payments,
    ) {}

    public function settings(bool $lock = false): array
    {
        $row = AdminAiSetting::query()->where('key', 'dashboard_insights')->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return ($row?->value ?? []) + [
            'enabled' => false, 'model' => AdminGeminiModels::DEFAULT_MODEL,
            'prompt' => DashboardInsightsPrompt::DEFAULT_PROMPT, 'instructions' => '',
            'revision' => null, 'verified_model' => null, 'verified_connection' => null,
        ];
    }

    public function save(array $data): array
    {
        $key = $this->shared->connection()['api_key'] ?? '';
        $before = $this->settings();
        $reset = $data['reset'] ?? false;
        if (!$reset && $data['model'] !== $before['model'] && !in_array($data['model'], $this->models->available($key), true)) {
            throw new DomainException('model_unavailable');
        }

        return DB::transaction(function () use ($data, $key, $before, $reset) {
            $current = $this->settings(true);
            if ($before['revision'] !== $current['revision'] || $key !== ($this->shared->connection()['api_key'] ?? '')) {
                throw new DomainException('settings_changed');
            }
            $settings = $reset ? [
                'enabled' => false, 'model' => AdminGeminiModels::DEFAULT_MODEL,
                'prompt' => DashboardInsightsPrompt::DEFAULT_PROMPT, 'instructions' => '',
            ] : [
                'enabled' => $data['enabled'], 'model' => $data['model'],
                'prompt' => $data['prompt'], 'instructions' => $data['instructions'] ?? '',
            ];
            $settings += ['revision' => (string) Str::uuid(), 'verified_model' => null, 'verified_connection' => null];
            AdminAiSetting::updateOrCreate(['key' => 'dashboard_insights'], ['value' => $settings]);

            return $this->publicSettings($settings);
        }, 3);
    }

    public function publicSettings(?array $settings = null): array
    {
        $settings ??= $this->settings();
        $key = $this->shared->connection()['api_key'] ?? '';
        $verified = $key !== '' && $settings['verified_connection'] === $this->fingerprint($key);
        unset($settings['verified_connection']);
        $settings['verified_model'] = $verified ? $settings['verified_model'] : null;

        return $settings + ['has_key' => $key !== ''];
    }

    public function current(array $filters): array
    {
        $settings = $this->settings();
        $key = $this->shared->connection()['api_key'] ?? '';
        return ['enabled' => $settings['enabled'], 'has_key' => $key !== '',
            'analysis' => Cache::get($this->cacheKey($filters, $settings, $key))];
    }

    public function generate(array $filters, string $operation, array $preview = []): array
    {
        $settings = $this->settings();
        if (!$settings['enabled'] && $operation !== 'test_prompt') {
            throw new DomainException('feature_disabled');
        }

        $key = $this->shared->connection()['api_key'] ?? '';
        if ($key === '') {
            throw new DomainException('connection_required');
        }
        $cacheKey = $this->cacheKey($filters, $settings, $key);
        if ($operation === 'generate' && ($cached = Cache::get($cacheKey))) {
            return $cached;
        }
        $lock = Cache::lock($cacheKey.':lock', 45);
        if (!$lock->get()) {
            throw new DomainException('generation_in_progress');
        }

        try {
            if ($operation === 'generate' && ($cached = Cache::get($cacheKey))) {
                return $cached;
            }
            if ($this->gemini->cooldown()) {
                throw new DomainException('quota_limited');
            }

            $data = $this->dashboard->get($filters);
            $kpis = $data['kpis'];
            if (($kpis['students'] + $kpis['instructors']) === 0 && $kpis['enrollments'] === 0 && (float) $kpis['revenue'] === 0.0) {
                throw new DomainException('insufficient_data');
            }
            $metrics = $this->metrics($data);
            $settingsForPrompt = $preview + $settings;
            $result = $this->gemini->generateInsights($key, $settingsForPrompt['model'], $operation,
                $this->prompt->payload($metrics, $settingsForPrompt, $key, $data['currency']),
                fn ($response) => $this->prompt->validate($response, $metrics));

            if ($settings['revision'] !== $this->settings()['revision'] || $key !== ($this->shared->connection()['api_key'] ?? '')) {
                throw new DomainException('settings_changed');
            }
            $analysis = $result + ['generated_at' => now('UTC')->toIso8601String(), 'currency' => $data['currency']];
            if ($operation !== 'test_prompt') {
                Cache::put($cacheKey, $analysis, now()->addHours(24));
            }

            if ($settings['model'] === $settingsForPrompt['model']) {
                DB::transaction(function () use ($settings, $key) {
                    $current = $this->settings(true);
                    if ($settings['revision'] === $current['revision'] && $key === ($this->shared->connection()['api_key'] ?? '')) {
                        AdminAiSetting::updateOrCreate(['key' => 'dashboard_insights'], ['value' => [
                            ...$current, 'verified_model' => $current['model'], 'verified_connection' => $this->fingerprint($key),
                        ]]);
                    }
                }, 3);
            }

            return $analysis;
        } finally {
            $lock->release();
        }
    }

    private function metrics(array $data): array
    {
        $from = Carbon::parse($data['period']['from'], 'UTC');
        $to = Carbon::parse($data['period']['to'], 'UTC');
        $length = (int) $from->diffInDays($to) + 1;
        $previous = $this->payments->statistics([
            'from' => $from->copy()->subDays($length)->toDateString(),
            'to' => $from->copy()->subDay()->toDateString(),
            'currency' => $data['currency'],
        ]);
        $previousUsers = User::query()->whereIn('role', ['student', 'instructor'])
            ->where('created_at', '>=', $from->copy()->subDays($length))->where('created_at', '<', $from)->count();
        $growth = collect($data['user_growth']);
        $performance = collect($data['learning_performance']);
        $attempts = $performance->sum('attempts');

        return array_filter($data['kpis'] + $data['action_center'] + [
            'users' => $data['total_users'],
            'new_students' => (int) $growth->sum('students'),
            'new_instructors' => (int) $growth->sum('instructors'),
            'previous_registrations' => $previousUsers,
            'previous_revenue' => $previous['revenue'],
            'quiz_attempts' => (int) $attempts,
            'average_quiz_score' => $attempts ? round($performance->sum(fn ($day) => $day['average_score'] * $day['attempts']) / $attempts, 1) : null,
            'quiz_pass_rate' => $attempts ? round($performance->sum(fn ($day) => $day['pass_rate'] * $day['attempts']) / $attempts, 1) : null,
        ], fn ($value) => $value !== null);
    }
    private function cacheKey(array $filters, array $settings, string $key): string
    {
        $today = now('UTC')->startOfDay();
        return 'admin-ai:dashboard:'.hash('sha256', json_encode([
            $filters['from'] ?? $today->copy()->subDays(29)->toDateString(),
            $filters['to'] ?? $today->toDateString(), strtolower($filters['currency'] ?? $this->payments->currencies()[0] ?? 'usd'),
            $settings['model'], $settings['revision'], $this->fingerprint($key),
        ], JSON_THROW_ON_ERROR));
    }

    private function fingerprint(string $key): string
    {
        return hash_hmac('sha256', $key, (string) config('app.key'));
    }
}
