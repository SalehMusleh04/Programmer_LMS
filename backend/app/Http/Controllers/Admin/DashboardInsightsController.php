<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DashboardInsightsRequest;
use App\Services\Admin\AiAnalyticsReport;
use App\Services\Admin\DashboardInsights;
use DomainException;
use Illuminate\Http\JsonResponse;

class DashboardInsightsController extends Controller
{
    public function __construct(private readonly DashboardInsights $insights) {}

    public function show(DashboardInsightsRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->insights->current($request->validated())]);
    }

    public function settings(AiAnalyticsReport $usage): JsonResponse
    {
        $report = $usage->get(['feature' => 'dashboard_insights']);
        return response()->json(['data' => $this->insights->publicSettings() + [
            'usage' => $report['kpis'], 'trend' => $report['rows'],
        ]]);
    }

    public function save(DashboardInsightsRequest $request): JsonResponse
    {
        return $this->respond(fn () => $this->insights->save($request->validated()));
    }

    public function generate(DashboardInsightsRequest $request): JsonResponse
    {
        return $this->respond(fn () => $this->insights->generate($request->validated(), 'generate'));
    }

    public function refresh(DashboardInsightsRequest $request): JsonResponse
    {
        return $this->respond(fn () => $this->insights->generate($request->validated(), 'refresh'));
    }

    public function test(DashboardInsightsRequest $request): JsonResponse
    {
        return $this->respond(fn () => $this->insights->generate($request->validated(), 'test_prompt',
            array_filter($request->safe()->only(['model', 'prompt', 'instructions']), fn ($value) => $value !== null)));
    }

    private function respond(callable $action): JsonResponse
    {
        try {
            return response()->json(['data' => $action()]);
        } catch (DomainException $exception) {
            [$status, $message] = match ($exception->getMessage()) {
                'quota_limited' => [429, 'Gemini quota is temporarily limited.'],
                'connection_required' => [422, 'Configure the shared Gemini connection.'],
                'feature_disabled' => [422, 'Enable Dashboard AI Insights in settings.'],
                'model_unavailable' => [422, 'Select an available model.'],
                'insufficient_data' => [422, 'There is insufficient activity to generate insights.'],
                'settings_changed', 'generation_in_progress' => [409, 'Settings changed or another generation is in progress. Try again shortly.'],
                'invalid_response' => [502, 'Gemini returned analysis that could not be validated.'],
                default => [503, 'Gemini is temporarily unavailable.'],
            };

            return response()->json(['message' => $message], $status);
        }
    }
}
