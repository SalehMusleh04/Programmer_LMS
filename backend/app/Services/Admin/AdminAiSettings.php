<?php

namespace App\Services\Admin;

use App\Models\AdminAiSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminAiSettings
{
    public function connection(): array
    {
        return AdminAiSetting::where('key', 'gemini_connection')->first()?->value ?? [];
    }

    public function moderation(bool $lock = false): array
    {
        $row = AdminAiSetting::where('key', 'review_moderation')->when($lock, fn ($q) => $q->lockForUpdate())->first();

        return ($row?->value ?? []) + [
            'enabled' => false, 'mode' => 'manual', 'model' => AdminGeminiModels::DEFAULT_MODEL,
            'instructions' => '', 'revision' => null, 'verified_model' => null,
        ];
    }

    public function saveConnection(string $key): void
    {
        DB::transaction(function () use ($key) {
            $current = $this->moderation(true);
            AdminAiSetting::updateOrCreate(['key' => 'review_moderation'], ['value' => [
                ...$current, 'revision' => (string) Str::uuid(), 'verified_model' => null,
            ]]);
            AdminAiSetting::updateOrCreate(['key' => 'gemini_connection'], ['value' => ['api_key' => $key]]);
        }, 3);
    }

    public function saveModeration(array $data, ?string $revision = null, array $available = []): array
    {
        $data = array_intersect_key($data, array_flip(['enabled', 'mode', 'model', 'instructions']));

        return DB::transaction(function () use ($data, $revision, $available) {
            $current = $this->moderation(true);
            $value = [...$current, ...$data, 'revision' => (string) Str::uuid()];
            if ($current['model'] !== $value['model']) {
                if ($current['revision'] !== $revision) {
                    throw new \DomainException('settings_changed');
                }
                if (!isset(AdminGeminiModels::COMPATIBLE[$value['model']]) || !in_array($value['model'], $available, true)) {
                    throw new \DomainException('model_unavailable');
                }
                $value['verified_model'] = null;
            }
            AdminAiSetting::updateOrCreate(['key' => 'review_moderation'], ['value' => $value]);

            return $value;
        }, 3);
    }

    public function verifyModel(string $model, ?string $revision): bool
    {
        return DB::transaction(function () use ($model, $revision) {
            $current = $this->moderation(true);
            if ($current['revision'] === $revision && $current['model'] === $model) {
                AdminAiSetting::updateOrCreate(['key' => 'review_moderation'], ['value' => [...$current, 'verified_model' => $model]]);
                return true;
            }
            return false;
        }, 3);
    }
}
