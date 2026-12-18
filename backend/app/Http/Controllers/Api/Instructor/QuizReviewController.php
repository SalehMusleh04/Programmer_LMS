<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\QuizReviewRequest;
use App\Services\Instructor\QuizReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QuizReviewController extends Controller
{
    public function __construct(private readonly QuizReviewService $reviews) {}

    public function show(Request $request, int $quiz, int $attempt): JsonResponse
    {
        return response()->json($this->reviews->show($request->user(), $quiz, $attempt))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(QuizReviewRequest $request, int $quiz, int $attempt): JsonResponse
    {
        return $this->change($request, $quiz, $attempt, 'edit');
    }

    public function approve(QuizReviewRequest $request, int $quiz, int $attempt): JsonResponse
    {
        return $this->change($request, $quiz, $attempt, 'approve');
    }

    public function publish(QuizReviewRequest $request, int $quiz, int $attempt): JsonResponse
    {
        return $this->change($request, $quiz, $attempt, 'publish');
    }

    private function change(QuizReviewRequest $request, int $quiz, int $attempt, string $action): JsonResponse
    {
        return response()->json($this->reviews->change($request->user(), $quiz, $attempt, $action, $request->validated()))
            ->header('Cache-Control', 'private, no-store');
    }
}
