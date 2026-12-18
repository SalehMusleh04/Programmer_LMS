<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserIndexRequest;
use App\Services\Admin\UserCsvExport;
use App\Services\Admin\UserStatistics;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserReportingController extends Controller
{
    public function statistics(UserIndexRequest $request, UserStatistics $statistics): JsonResponse
    {
        return response()->json(['data' => $statistics->get()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(UserIndexRequest $request, UserCsvExport $export): StreamedResponse
    {
        return $export->download($request->safe()->except(['page', 'per_page']));
    }
}
