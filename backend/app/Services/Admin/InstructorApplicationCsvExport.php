<?php

namespace App\Services\Admin;

use App\Models\InstructorApplication;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstructorApplicationCsvExport
{
    public function __construct(private readonly InstructorApplicationQuery $applications) {}

    public function download(array $filters): StreamedResponse
    {
        return response()->streamDownload(function () use ($filters) {
            $output = fopen('php://output', 'w');

            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['Application ID', 'Applicant', 'Specialization', 'Experience (years)', 'Submitted At (UTC)', 'Status'], ',', '"', '');

                foreach ($this->rows($filters) as $application) {
                    fputcsv($output, [
                        $application->id,
                        CsvCellSanitizer::text($application->user?->name ?? ''),
                        CsvCellSanitizer::text($application->specialization ?? ''),
                        $application->experience_years,
                        $application->created_at?->copy()->utc()->format('Y-m-d H:i:s'),
                        CsvCellSanitizer::text($application->status),
                    ], ',', '"', '');
                }
            } finally {
                fclose($output);
            }
        }, 'athar-instructor-applications.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return Generator<int, InstructorApplication> */
    private function rows(array $filters): Generator
    {
        $query = $this->applications->filtered($filters)
            ->select(['id', 'user_id', 'specialization', 'experience_years', 'created_at', 'status'])
            ->with('user:id,name');

        $dated = $this->applications->newestFirst((clone $query)->whereNotNull('created_at'));
        $cursor = null;
        do {
            $batch = (clone $dated)->cursorPaginate(500, cursor: $cursor ?? '');
            foreach ($batch as $application) {
                yield $application;
            }
            $cursor = $batch->nextCursor();
        } while ($cursor !== null);

        // MySQL sorts null submission dates last. Cursor pagination needs non-null sort keys.
        foreach ($query->whereNull('created_at')->lazyByIdDesc(500) as $application) {
            yield $application;
        }
    }
}
