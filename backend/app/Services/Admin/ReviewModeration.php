<?php

namespace App\Services\Admin;

use App\Jobs\AnalyzeAdminReview;
use App\Models\Review;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReviewModeration
{
    public function __construct(private readonly AdminAiSettings $settings, private readonly AdminGeminiClient $gemini) {}

    public function visible(int $id, bool $hidden, int $admin, string $reason, bool $override): Review
    {
        return DB::transaction(function () use ($id, $hidden, $admin, $reason, $override) {
            $review = $this->all()->lockForUpdate()->findOrFail($id);
            $data = $this->data($review);
            $event = $this->event($review, $hidden, $review->moderation_status, $override ? 'override' : ($hidden ? 'hide' : 'restore'), $reason, $admin);
            $data['admin_decision'] = $event;
            if (isset($data['analysis'])) {
                $data['analysis']['needs_human'] = false;
            }
            $data['history'][] = $event;
            $review->forceFill(['is_hidden' => $hidden, 'moderation_data' => $data])->save();

            return $review;
        }, 3);
    }

    public function enqueue(int $id, string $operation, string $requestId, bool $automatic = false): bool
    {
        $queued = DB::transaction(function () use ($id, $operation, $requestId, $automatic) {
            $settings = $this->settings->moderation(true);
            if (!$this->allowed($settings, $automatic)) {
                return false;
            }
            $review = $this->all()->lockForUpdate()->find($id);
            if (!$review) {
                return false;
            }
            $data = $this->data($review);
            $attempt = $data['analysis'] ?? [];
            if (in_array($requestId, $data['requests'] ?? [], true) || $review->moderation_status === 'analyzing') {
                return false;
            }
            $permitted = match ($operation) {
                'analyze' => $review->moderation_status === 'pending',
                'retry' => $review->moderation_status === 'failed',
                'recheck' => in_array($review->moderation_status, ['clear', 'flagged'], true),
                default => false,
            };
            if (!$permitted) {
                return false;
            }

            $data['requests'][] = $requestId;
            $data['analysis'] = [
                'id' => $requestId, 'revision' => $data['revision'],
                'fingerprint' => $this->fingerprint($review),
                'settings_revision' => $settings['revision'],
                'model' => $settings['model'], 'queued_at' => now('UTC')->toIso8601String(),
                'automatic' => $automatic,
                'operation' => $operation,
                'retry_count' => $operation === 'retry' ? (int) ($attempt['retry_count'] ?? 0) + 1 : 0,
            ];
            $review->forceFill(['moderation_status' => 'analyzing', 'moderation_data' => $data])->save();

            return true;
        }, 3);

        if ($queued) {
            AnalyzeAdminReview::dispatch($id, $requestId);
        }

        return $queued;
    }

    public function run(int $id, string $attemptId): void
    {
        $context = DB::transaction(function () use ($id, $attemptId) {
            $settings = $this->settings->moderation(true);
            $review = $this->all()->lockForUpdate()->find($id);
            $attempt = $review?->moderation_data['analysis'] ?? [];
            if (!$this->matches($review, $attempt, $attemptId) || isset($attempt['started_at'])) {
                return null;
            }
            if (!$this->current($settings, $attempt)) {
                $this->finish($review, $attempt, null, 'settings_changed');
                return null;
            }
            $data = $this->data($review);
            $data['analysis']['started_at'] = now('UTC')->toIso8601String();
            $review->forceFill(['moderation_data' => $data])->save();

            return [$settings, $attempt, $review->comment ?? '', $this->settings->connection()['api_key'] ?? ''];
        }, 3);

        if (!$context) {
            return;
        }
        [$settings, $attempt, $comment, $key] = $context;
        $result = null;
        $error = null;
        try {
            if (!$this->current($this->settings->moderation(), $attempt)) {
                throw new \DomainException('settings_changed');
            }
            if ($this->gemini->cooldown()) {
                throw new \DomainException('quota_cooldown');
            }
            if (trim($comment) === '') {
                $result = ['classification' => 'legitimate_feedback', 'recommendation' => 'allow',
                    'explanation' => 'No comment to analyze.', 'explanation_source' => 'policy'];
            } else {
                $result = $this->gemini->generate($key, $settings['model'], $comment, $settings['instructions'], 'moderation', $attemptId);
            }
        } catch (\DomainException $exception) {
            $error = $exception->getMessage();
        } catch (\Throwable) {
            $error = 'service_unavailable';
        }

        DB::transaction(function () use ($id, $attemptId, $result, $error) {
            $settings = $this->settings->moderation(true);
            $review = $this->all()->lockForUpdate()->find($id);
            $attempt = $review?->moderation_data['analysis'] ?? [];
            if (!$this->matches($review, $attempt, $attemptId)) {
                return;
            }
            if (!$this->current($settings, $attempt)) {
                $this->finish($review, $attempt, null, 'settings_changed');
                return;
            }
            $this->finish($review, $attempt, $result, $error, $settings['mode'] === 'automatic');
        }, 3);
    }

    public function scan(): void
    {
        $settings = $this->settings->moderation();
        $this->all()->where('moderation_status', 'analyzing')->where('updated_at', '<', now()->subMinutes(5))
            ->select('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($row) {
                        $review = $this->all()->lockForUpdate()->find($row->id);
                        $attempt = $review?->moderation_data['analysis'] ?? [];
                        if ($review && $review->moderation_status === 'analyzing' && isset($attempt['id'])
                            && now()->diffInSeconds($attempt['started_at'] ?? $attempt['queued_at'], true) > 300) {
                            $this->finish($review, $attempt, null, 'attempt_expired');
                        }
                    }, 3);
                }
            });
        if (!$this->allowed($settings, true)) {
            return;
        }
        $ids = $this->all()->where(function ($query) {
            $query->where('moderation_status', 'pending')->orWhere(function ($retry) {
                $retry->where('moderation_status', 'failed')
                    ->whereIn('moderation_data->analysis->error', ['transport_error', 'provider_error', 'quota_limited', 'quota_cooldown', 'attempt_expired', 'settings_changed'])
                    ->where('moderation_data->analysis->retry_count', '<', 1)
                    ->where('updated_at', '<', now()->subMinutes(5));
            });
        })->orderBy('id')->limit(5)->get(['id', 'moderation_status']);
        foreach ($ids as $row) {
            $this->enqueue($row->id, $row->moderation_status === 'failed' ? 'retry' : 'analyze', (string) Str::uuid(), true);
        }
    }

    public function countOverrides(\DateTimeInterface $since): int
    {
        $total = 0;
        foreach ($this->all()->whereNotNull('moderation_data')->select(['id', 'moderation_data'])->lazyById(250) as $review) {
            foreach ($review->moderation_data['history'] ?? [] as $event) {
                if (($event['action'] ?? null) === 'override' && ($event['at'] ?? '') >= $since->format(DATE_ATOM)) {
                    $total++;
                }
            }
        }

        return $total;
    }

    private function finish(Review $review, array $attempt, ?array $result, ?string $error, bool $autoHide = false): void
    {
        $data = $this->data($review);
        $flagged = $result && $result['recommendation'] !== 'allow';
        $hide = $autoHide && ($result['recommendation'] ?? null) === 'hide' && empty($data['admin_decision']);
        $status = $error ? 'failed' : ($flagged ? 'flagged' : 'clear');
        $hidden = $review->is_hidden || $hide;
        $data['analysis'] = [...$attempt, ...($result ?? []), 'finished_at' => now('UTC')->toIso8601String(),
            'error' => $error, 'needs_human' => $flagged && !$hide && empty($data['admin_decision'])];
        $data['history'][] = $this->event($review, $hidden, $status, $hide ? 'hide' : ($attempt['operation'] ?? 'analyze'),
            $error ?? $result['classification'] ?? 'reviewed') + (isset($attempt['operation']) ? ['analysis_operation' => $attempt['operation']] : []);
        $review->forceFill(['is_hidden' => $hidden, 'moderation_status' => $status, 'moderation_data' => $data])->save();
    }

    private function event(Review $review, bool $hidden, string $status, string $action, string $reason, ?int $admin = null): array
    {
        return [
            'id' => (string) Str::uuid(), 'action' => $action, 'source' => $admin ? 'admin' : 'ai',
            'admin_id' => $admin, 'reason' => $reason, 'at' => now('UTC')->toIso8601String(),
            'revision' => $this->data($review)['revision'], 'previous_hidden' => $review->is_hidden,
            'is_hidden' => $hidden, 'previous_status' => $review->moderation_status, 'status' => $status,
        ];
    }

    private function allowed(array $settings, bool $automatic, bool $checkCooldown = true): bool
    {
        return $settings['enabled'] && (!$automatic || $settings['mode'] !== 'manual')
            && isset(AdminGeminiModels::COMPATIBLE[$settings['model']])
            && $settings['verified_model'] === $settings['model']
            && (!$checkCooldown || !$this->gemini->cooldown())
            && !empty($this->settings->connection()['api_key']);
    }

    private function current(array $settings, array $attempt): bool
    {
        return $settings['revision'] === $attempt['settings_revision']
            && $this->allowed($settings, $attempt['automatic'], checkCooldown: false);
    }

    private function matches(?Review $review, array $attempt, string $id): bool
    {
        return $review && $review->moderation_status === 'analyzing' && ($attempt['id'] ?? null) === $id
            && $attempt['revision'] === $this->data($review)['revision']
            && $attempt['fingerprint'] === $this->fingerprint($review);
    }

    private function fingerprint(Review $review): string
    {
        return hash('sha256', $review->rating."\n".$review->comment);
    }

    private function all()
    {
        return Review::withoutGlobalScope(Review::VISIBILITY_SCOPE);
    }

    private function data(Review $review): array
    {
        return ($review->moderation_data ?? []) + ['version' => 1, 'revision' => 1, 'history' => []];
    }
}
