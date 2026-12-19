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
    public function __construct(private readonly AIQuizService $quizzes) {}

    public function index(Request $request, int $quiz): JsonResponse
    {
        $request->validate(['page' => 'sometimes|integer|min:1']);
        $rows = $this->quizzes->submittedAttempts($request->user(), $quiz)
            ->with('user:id,name')->latest('submitted_at')->orderByDesc('id')
            ->paginate(10, ['id', 'user_id', 'attempt_number', 'submitted_at', 'status', 'reviewed_at', 'published_at'])
            ->through(fn ($row) => $row->only(['id', 'attempt_number', 'submitted_at', 'status', 'reviewed_at', 'published_at']) + [
                'student_name' => $row->user?->name,
            ]);

        return response()->json($rows)->header('Cache-Control', 'private, no-store');
    }

    private function owned(Request $request, int $quiz, int $id, bool $lock = false): QuizAttempt
    {
        return $this->quizzes->submittedAttempts($request->user(), $quiz)
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function show(Request $request, int $quiz, int $attempt): JsonResponse
    {
        $record = $this->owned($request, $quiz, $attempt);
        $questions = $record->questions()->get(['id', 'order', 'type', 'marks', 'auto_marks', 'override_marks', 'grading_results']);
        $data = $record->only(['id', 'status', 'submitted_at', 'reviewed_at', 'published_at']);
        $data['total_marks'] = $record->config_snapshot['settings']['total_marks'];
        $data['requires_review'] = (bool) ($record->config_snapshot['settings']['requires_review'] ?? false)
            || $questions->contains(fn ($q) => $q->manualGrading());
        $data['unmarked_question_ids'] = $questions->filter(fn ($q) => $q->needsManualMark())->pluck('id')->all();
        $data['can_retry'] = in_array($record->status, ['submitted', 'expired', 'grading'], true)
            && ! $record->published_at && ($questions->contains(fn ($q) => ($q->grading_results['state'] ?? null) === 'blocked')
                || $record->gradingIsStale());
        if (in_array($record->status, ['completed', 'pending_review'], true) && ! $data['unmarked_question_ids']) {
            $data += $record->only(['earned_marks', 'score', 'passed']);
        }
        $data['questions'] = $questions->map(fn ($q) => $q->only(['id', 'order', 'type', 'marks', 'auto_marks']) + [
            'override_marks' => $q->override_marks,
            'needs_manual_mark' => $q->needsManualMark(),
            'earned_marks' => $q->override_marks ?? $q->auto_marks,
            'grading' => $q->gradingSummary(),
        ]);

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function retry(Request $request, int $quiz, int $attempt): JsonResponse
    {
        return DB::transaction(function () use ($request, $quiz, $attempt) {
            $record = $this->owned($request, $quiz, $attempt, true);
            abort_unless(in_array($record->status, ['submitted', 'expired', 'grading'], true) && ! $record->published_at, 409);
            $blocked = $record->questions()->whereNull('auto_marks')->where('grading_results->state', 'blocked')
                ->lockForUpdate()->first();
            if ($blocked) {
                $blocked->update(['grading_results' => null]);
            } else {
                // Recover orphaned work, including attempts submitted before grading was available.
                abort_unless($record->gradingIsStale(), 409, 'Grading is still active.');
            }
            $record->touch();
            Bus::dispatch(new GradeQuizAttempt($record->id));

            return response()->json(['id' => $record->id, 'queued' => true], 202);
        });
    }
}
