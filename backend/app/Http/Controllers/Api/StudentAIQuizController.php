<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\QuizAnswersRequest;
use App\Models\QuizAttempt;
use App\Services\Student\QuizAnswerService;
use App\Services\Student\QuizAttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentAIQuizController extends Controller
{
    public function __construct(
        private readonly QuizAttemptService $attempts,
        private readonly QuizAnswerService $answers,
    ) {}

    public function index(Request $request, int $course): JsonResponse
    {
        return response()->json(['quizzes' => $this->attempts->catalog($request->user(), $course)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $request, int $course, int $quiz): JsonResponse
    {
        return $this->present($this->attempts->start($request->user(), $course, $quiz));
    }

    public function show(Request $request, int $course, int $quiz, int $attempt): JsonResponse
    {
        return $this->present($this->attempts->find($request->user(), $course, $quiz, $attempt));
    }

    public function result(Request $request, int $course, int $quiz, int $attempt): JsonResponse
    {
        // Read the total and breakdown together even during a published correction.
        return DB::transaction(fn () => $this->presentResult(
            $this->attempts->find($request->user(), $course, $quiz, $attempt)
        ));
    }

    private function presentResult(QuizAttempt $record): JsonResponse
    {
        abort_if(! $record->submitted_at, 409, 'This attempt has not been submitted.');
        $data = $record->only(['id', 'status', 'submitted_at']);
        $published = $record->status === 'completed' && $record->published_at?->lte(now());
        if ($published) {
            $data += $record->only(['earned_marks', 'score', 'passed', 'published_at', 'instructor_feedback']);
            $data += array_intersect_key($record->config_snapshot['settings'], array_flip(['total_marks', 'pass_score']));
            $data['questions'] = $record->questions()->get(['id', 'order', 'type', 'marks', 'auto_marks', 'override_marks', 'instructor_feedback'])
                ->map(fn ($q) => $q->only(['id', 'order', 'type', 'marks', 'instructor_feedback']) + [
                    'earned_marks' => $q->override_marks ?? $q->auto_marks,
                ]);
        } elseif (in_array($record->status, ['submitted', 'expired', 'grading'], true)) {
            $data['delayed'] = $record->gradingIsStale()
                || $record->questions()->where('grading_results->state', 'blocked')->exists();
        }

        return response()->json($data, $published ? 200 : 202)->header('Cache-Control', 'private, no-store');
    }

    public function saveAnswers(QuizAnswersRequest $request, int $course, int $quiz, int $attempt): JsonResponse
    {
        return $this->write($request, $course, $quiz, $attempt, false);
    }

    public function submit(QuizAnswersRequest $request, int $course, int $quiz, int $attempt): JsonResponse
    {
        return $this->write($request, $course, $quiz, $attempt, true);
    }

    private function write(QuizAnswersRequest $request, int $course, int $quiz, int $attempt, bool $submit): JsonResponse
    {
        $changes = $request->validated('answers', []);
        $result = $this->answers->store($request->user(), $course, $quiz, $attempt, $changes, $submit);
        $late = $result['status'] === 'expired' && (! $submit || $changes);

        return response()->json($result, $late ? 409 : 200)->header('Cache-Control', 'private, no-store');
    }

    private function present(QuizAttempt $attempt): JsonResponse
    {
        // Never serialize the snapshot or a question model directly, even in review states.
        $snapshot = $attempt->config_snapshot;
        $status = $this->attempts->status($attempt);
        $data = $attempt->only(['id', 'quiz_id', 'attempt_number', 'started_at', 'expires_at', 'submitted_at']);
        $data['status'] = $status;
        $data['server_time'] = now()->toISOString();
        $data['quiz'] = array_intersect_key($snapshot['settings'], array_flip([
            'title', 'difficulty', 'programming_language', 'questions_count', 'total_marks',
            'duration_minutes', 'pass_score', 'requires_review',
        ]));
        if ($status === 'in_progress') {
            $data['questions'] = $attempt->questions()->get([
                'id', 'order', 'type', 'question_text', 'options', 'starter_code', 'marks', 'student_answer',
            ])->map(function ($question) {
                $answer = $question->student_answer;

                return $question->only(['id', 'order', 'type', 'question_text', 'options', 'starter_code', 'marks']) + [
                    'student_answer' => $answer['value'] ?? null,
                    'revision' => $answer['revision'] ?? 0,
                ];
            });
        } elseif ($status === 'failed') {
            $data['reason'] = $snapshot['failure'] ?? 'generation_timeout';
        }

        return response()->json($data, $status === 'generating' ? 202 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
}
