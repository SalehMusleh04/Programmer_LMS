<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ReviewAnalysisRequest;
use App\Http\Requests\Admin\ReviewIndexRequest;
use App\Http\Requests\Admin\ReviewVisibilityRequest;
use App\Http\Resources\Admin\ModeratedReviewResource;
use App\Models\Review;
use App\Services\Admin\ReviewModeration;
use App\Services\Admin\ReviewReporting;

class ReviewModerationController
{
    public function index(ReviewIndexRequest $request, ReviewReporting $reporting)
    {
        return ModeratedReviewResource::collection($reporting->listing($request->validated())->paginate($request->integer('per_page', 15)));
    }

    public function statistics(ReviewIndexRequest $request, ReviewReporting $reporting)
    {
        return response()->json(['data' => $reporting->statistics($request->validated())]);
    }

    public function show(int $id)
    {
        return new ModeratedReviewResource(Review::withoutGlobalScope(Review::VISIBILITY_SCOPE)
            ->with(['user', 'reviewable'])->findOrFail($id));
    }

    public function visibility(int $id, ReviewVisibilityRequest $request, ReviewModeration $moderation)
    {
        $review = $moderation->visible($id, $request->boolean('is_hidden'), $request->user()->id,
            $request->validated('reason'), $request->boolean('override'));

        return new ModeratedReviewResource($review->load(['user', 'reviewable']));
    }

    public function analysis(int $id, ReviewAnalysisRequest $request, ReviewModeration $moderation)
    {
        $review = Review::withoutGlobalScope(Review::VISIBILITY_SCOPE)->findOrFail($id);
        $requestId = $request->validated('request_id');
        $accepted = in_array($requestId, $review->moderation_data['requests'] ?? [], true)
            || $moderation->enqueue($id, $request->validated('operation'), $requestId);
        if (!$accepted) {
            return response()->json(['message' => 'Analysis is unavailable for the current settings or review state.'], 409);
        }

        return response()->json(['data' => ['attempt_id' => $requestId]], 202);
    }
}
