<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InstructorApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class InstructorApplicationController extends Controller
{
    // GET /api/instructor-applications/{application}/cv  -> admin or the applicant only
    public function cv(Request $request, InstructorApplication $application)
    {
        $user = $request->user();

        if (! $user->isAdmin() && $user->id !== $application->user_id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        if (! $application->cv_file || ! Storage::disk('local')->exists($application->cv_file)) {
            return response()->json(['message' => 'CV file not found.'], 404);
        }

        // inline = open in the browser tab instead of forcing a download
        return Storage::disk('local')->response($application->cv_file, 'cv-' . $application->user_id . '.pdf', [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline',
        ]);
    }
}
