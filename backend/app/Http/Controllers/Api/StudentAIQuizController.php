<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\QuizAttempt;
use App\Services\Student\QuizAttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentAIQuizController extends Controller
{
    public function __construct(private readonly QuizAttemptService $attempts) {}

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

    private function present(QuizAttempt $attempt): JsonResponse
    {
        // Never serialize the snapshot or a question model directly, even in review states.
        $snapshot = $attempt->config_snapshot;
        $status = $this->attempts->status($attempt);
        $data = $attempt->only(['id', 'quiz_id', 'attempt_number', 'started_at', 'expires_at']);
        $data['status'] = $status;
        $data['server_time'] = now()->toISOString();
        $data['quiz'] = array_intersect_key($snapshot['settings'], array_flip([
            'title', 'difficulty', 'programming_language', 'questions_count', 'total_marks',
            'duration_minutes', 'pass_score', 'requires_review',
        ]));
        if ($status === 'in_progress') {
            $data['questions'] = $attempt->questions()->get([
                'id', 'order', 'type', 'question_text', 'options', 'starter_code', 'marks',
            ]);
        } elseif ($status === 'failed') {
            $data['reason'] = $snapshot['failure'] ?? 'generation_timeout';
        }

        return response()->json($data, $status === 'generating' ? 202 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
}
