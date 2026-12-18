<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InstructorApplicationIndexRequest;
use App\Services\Admin\InstructorApplicationCsvExport;
use App\Services\Admin\InstructorApplicationQuery;
use App\Services\Admin\InstructorApplicationStatistics;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstructorApplicationReportingController extends Controller
{
    public function statistics(InstructorApplicationStatistics $statistics): JsonResponse
    {
        return response()->json(['data' => $statistics->get()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(InstructorApplicationIndexRequest $request, InstructorApplicationCsvExport $export): StreamedResponse
    {
        return $export->download($request->safe()->except(['page', 'per_page']));
    }

    public function specializations(InstructorApplicationQuery $applications): JsonResponse
    {
        return response()->json(['data' => $applications->specializations()])
            ->header('Cache-Control', 'private, no-store');
    }
}
