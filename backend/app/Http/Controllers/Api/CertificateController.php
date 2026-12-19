<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CertificateController extends Controller
{
    // GET /api/my-certificates  (student)
    // 1) issues any certificate the student has earned but not received yet
    // 2) returns the certificates + the courses still in progress
    public function index(Request $request)
    {
        $user = $request->user();

        $enrollments = Enrollment::where('user_id', $user->id)
            ->with('course:id,title,thumbnail,instructor_id')
            ->get();

        $inProgress = [];

        foreach ($enrollments as $enrollment) {
            if (! $enrollment->course) continue;

            $finalScore = $this->finalScore($user, $enrollment->course);

            // earned = all lessons done (completed_at) + final exam passed (if the course has one)
            if ($enrollment->completed_at && $finalScore !== null) {
                $this->issue($user, $enrollment->course, $finalScore);
            } else {
                $inProgress[] = [
                    'course_id'        => $enrollment->course->id,
                    'title'            => $enrollment->course->title,
                    'progress_percent' => $enrollment->progress_percent,
                    'lessons_done'     => (bool) $enrollment->completed_at,
                    'final_required'   => $enrollment->course->quizzes()->exists(),
                    'final_passed'     => $finalScore !== null,
                ];
            }
        }

        $certificates = Certificate::where('user_id', $user->id)
            ->with('course:id,title,thumbnail,instructor_id', 'course.instructor:id,name')
            ->latest('issued_at')
            ->get()
            ->map(fn ($certificate) => $this->format($certificate));

        return response()->json([
            'certificates' => $certificates,
            'in_progress'  => $inProgress,
        ]);
    }

    // GET /api/certificates/verify/{code}  (public) -> anyone can check a certificate
    public function verify(string $code)
    {
        $certificate = Certificate::where('certificate_code', strtoupper(trim($code)))
            ->with('user:id,name', 'course:id,title,instructor_id', 'course.instructor:id,name')
            ->first();

        if (! $certificate) {
            return response()->json(['valid' => false, 'message' => 'No certificate found with this code.'], 404);
        }

        return response()->json(['valid' => true] + $this->format($certificate));
    }

    // GET /api/certificates/{code}/pdf  (public, the code is the "key")
    public function pdf(string $code)
    {
        $certificate = Certificate::where('certificate_code', strtoupper(trim($code)))
            ->with('user:id,name', 'course:id,title,instructor_id', 'course.instructor:id,name')
            ->firstOrFail();

        $pdf = Pdf::loadView('certificates.pdf', [
            'certificate' => $certificate,
            'verifyUrl'   => config('services.frontend_url') . '/verify/' . $certificate->certificate_code,
        ])->setPaper('a4', 'landscape');

        // stream = open in the browser (the user can still download it from there)
        return $pdf->stream($certificate->certificate_code . '.pdf');
    }

    // ---------- helpers ----------

    // best passing score of the course final exam
    // null = not passed yet / 100 = the course has no final exam
    private function finalScore(User $user, Course $course): ?int
    {
        $finalQuizIds = $course->quizzes()->pluck('id');

        if ($finalQuizIds->isEmpty()) return 100;

        $best = QuizAttempt::where('user_id', $user->id)
            ->released()
            ->whereIn('quiz_id', $finalQuizIds)
            ->where('passed', true)
            ->max('score');

        return $best !== null ? (int) $best : null;
    }

    private function issue(User $user, Course $course, int $finalScore): void
    {
        // firstOrCreate + the unique index -> never two certificates for the same course
        Certificate::firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            [
                'certificate_code' => $this->newCode(),
                'final_score'      => $finalScore,
                'issued_at'        => now(),
            ]
        );
    }

    // e.g. CERT-2026-A8F3K9QZ
    private function newCode(): string
    {
        do {
            $code = 'CERT-' . now()->year . '-' . strtoupper(Str::random(8));
        } while (Certificate::where('certificate_code', $code)->exists());

        return $code;
    }

    private function format(Certificate $certificate): array
    {
        return [
            'id'          => $certificate->id,
            'code'        => $certificate->certificate_code,
            'final_score' => $certificate->final_score,
            'issued_at'   => $certificate->issued_at,
            'student'     => $certificate->user?->name,
            'course'      => [
                'id'         => $certificate->course?->id,
                'title'      => $certificate->course?->title,
                'thumbnail'  => HomeController::fileUrl($certificate->course?->thumbnail),
                'instructor' => $certificate->course?->instructor?->name,
            ],
            'pdf_url'     => url('/api/certificates/' . $certificate->certificate_code . '/pdf'),
        ];
    }
}
