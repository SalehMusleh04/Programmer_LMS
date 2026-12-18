<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Jobs\GradeQuizAttempt;
use App\Models\QuizAttempt;
use App\Services\Instructor\AIQuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

final class QuizGradingController extends Controller
{
    public function __construct(private readonly AIQuizService $quizzes)
    {
    }

    private function owned(Request $request, int $quiz, int $id, bool $lock = false): QuizAttempt
    {
        $assessment = $this->quizzes->owned($request->user())->findOrFail($quiz);

        return $assessment->attempts()->whereNotNull('config_snapshot')->whereNotNull('submitted_at')
            ->when($lock, fn($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function show(Request $request, int $quiz, int $attempt): JsonResponse
    {
        $record = $this->owned($request, $quiz, $attempt);
        $questions = $record->questions()->get(['id', 'order', 'type', 'marks', 'auto_marks', 'grading_results']);
        $data = $record->only(['id', 'status', 'submitted_at', 'published_at']);
        if (in_array($record->status, ['completed', 'pending_review'], true)) {
            $data += $record->only(['earned_marks', 'score', 'passed']);
        }
        $data['questions'] = $questions->map(fn($q) => $q->only(['id', 'order', 'type', 'marks', 'auto_marks']) + [
            'grading' => array_intersect_key($q->grading_results ?? [], array_flip([
                'state',
                'reason',
                'outcome',
                'passed',
                'total',
                'cases',
            ])),
        ]);

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function retry(Request $request, int $quiz, int $attempt): JsonResponse
    {
        return DB::transaction(function () use ($request, $quiz, $attempt) {
            $record = $this->owned($request, $quiz, $attempt, true);
            abort_unless(in_array($record->status, ['submitted', 'expired', 'grading'], true) && !$record->published_at, 409);
            $blocked = $record->questions()->whereNull('auto_marks')->where('grading_results->state', 'blocked')
                ->lockForUpdate()->first();
            if ($blocked) {
                $blocked->update(['grading_results' => null]);
            } else {
                // Recover orphaned work, including attempts submitted before grading was available.
                abort_if($record->updated_at->gt(now()->subMinutes(5))
                    || $record->questions()->where('updated_at', '>', now()->subMinutes(5))->exists(), 409, 'Grading is still active.');
            }
            $record->touch();
            Bus::dispatch(new GradeQuizAttempt($record->id));

            return response()->json(['id' => $record->id, 'queued' => true], 202);
        });
    }
}