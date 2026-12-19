<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DashboardRequest;
use App\Services\Admin\DashboardAnalytics;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(DashboardRequest $request, DashboardAnalytics $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->get($request->validated())]);
    }
}
