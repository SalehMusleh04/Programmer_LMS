<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAiSetting;
use App\Models\User;
use App\Services\Admin\AdminAiSettings;
use App\Services\Admin\AdminAiUsage;
use App\Services\Admin\AdminGeminiModels;
use App\Services\Admin\DashboardInsights;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardInsightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_generation_is_manual_and_invalid_refresh_preserves_cached_analysis(): void
    {
        Http::preventStrayRequests();
        $this->partialMock(AdminAiUsage::class)->shouldReceive('record');
        $model = AdminGeminiModels::DEFAULT_MODEL;
        $candidate = [
            'summary' => 'Review engagement before expanding the catalog.',
            'findings' => [[
                'category' => 'recommendation', 'title' => 'Review learners', 'detail' => 'Inspect registration activity.',
                'priority' => 'medium', 'metric' => 'students', 'value' => 1, 'destination' => 'users',
            ]],
        ];
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::sequence()
            ->push($this->response($candidate))
            ->push($this->response([...$candidate, 'findings' => [[...$candidate['findings'][0], 'value' => 25]]]))
            ->push($this->response([...$candidate, 'summary' => 'Preview follows the selected cohort.']))]);

        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $student = User::factory()->create(['role' => 'student']);
        app(AdminAiSettings::class)->saveConnection('fake-test-gemini-key');
        $settings = ['enabled' => true, 'model' => $model, 'prompt' => 'Describe meaningful patterns.', 'instructions' => 'Be concise.'];
        $api = '/api/admin/dashboard/insights';
        $this->postJson($api.'/generate')->assertUnprocessable();
        $this->putJson($api.'/settings', $settings)->assertOk();
        $this->getJson($api)->assertOk()->assertJsonPath('data.analysis', null);
        Http::assertNothingSent();

        $this->postJson($api.'/generate')->assertOk()->assertJsonPath('data.summary', $candidate['summary']);
        $this->postJson($api.'/generate')->assertOk()->assertJsonPath('data.summary', $candidate['summary']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => !str_contains($request->body(), $student->email)
            && !str_contains($request->body(), $student->name)
            && !str_contains($request->body(), 'fake-test-gemini-key'));

        $this->postJson($api.'/refresh')->assertStatus(502);
        $this->getJson($api)->assertJsonPath('data.analysis.summary', $candidate['summary']);
        $this->travel(61)->seconds();
        $this->postJson($api.'/test')->assertOk()->assertJsonPath('data.summary', 'Preview follows the selected cohort.');
        $this->getJson($api)->assertJsonPath('data.analysis.summary', $candidate['summary']);
        $this->getJson($api.'?currency=eur')->assertJsonPath('data.analysis', null);
        $this->travel(25)->hours();
        $this->getJson($api)->assertJsonPath('data.analysis', null);
        $moderation = AdminAiSetting::where('key', 'review_moderation')->first()->value;
        $this->putJson($api.'/settings', ['reset' => true])->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertSame($moderation, AdminAiSetting::where('key', 'review_moderation')->first()->value);
    }

    public function test_generation_lock_validation_and_connection_change(): void
    {
        Http::preventStrayRequests();
        $this->partialMock(AdminAiUsage::class)->shouldReceive('record');
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        User::factory()->create(['role' => 'student']);
        app(AdminAiSettings::class)->saveConnection('dashboard-fixture-original');
        $api = '/api/admin/dashboard/insights';
        $this->putJson($api.'/settings', ['enabled' => true, 'model' => AdminGeminiModels::DEFAULT_MODEL,
            'prompt' => 'Review enrollment patterns.'])->assertOk();
        $result = ['summary' => 'Review cohort activity.', 'findings' => [[
            'category' => 'recommendation', 'title' => 'Inspect activity', 'detail' => 'Review student registrations.',
            'priority' => 'low', 'metric' => 'students', 'value' => 1, 'destination' => 'users',
        ]]];
        Http::fake(function () use ($result) {
            try {
                app(DashboardInsights::class)->generate([], 'generate');
                $this->fail('Concurrent generation acquired a held lock.');
            } catch (DomainException $error) {
                $this->assertSame('generation_in_progress', $error->getMessage());
            }
            return Http::response($this->response($result));
        });
        $this->postJson($api.'/generate')->assertOk();
        Http::assertSentCount(1);
        $this->getJson($api.'/settings')->assertJsonPath('data.verified_model', AdminGeminiModels::DEFAULT_MODEL);

        app(AdminAiSettings::class)->saveConnection('dashboard-fixture-rotated');
        $this->getJson($api)->assertJsonPath('data.analysis', null);
        $this->getJson($api.'/settings')->assertJsonPath('data.verified_model', null);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $result['findings'][0]['destination'] = 'https://example.test';
        Http::fake(['*' => Http::sequence()->push($this->response($result))->push($this->response(['summary' => '<script>bad</script>']))]);
        $this->postJson($api.'/generate')->assertStatus(502);
        $this->postJson($api.'/generate')->assertStatus(502);
        $this->getJson($api)->assertJsonPath('data.analysis', null);
    }
    private function response(array $candidate): array
    {
        return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($candidate)]]]]]];
    }
}
