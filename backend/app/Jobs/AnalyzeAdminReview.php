<?php

namespace App\Jobs;

use App\Services\Admin\ReviewModeration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeAdminReview implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 40;

    public function __construct(public readonly int $reviewId, public readonly string $attemptId) {}

    public function handle(ReviewModeration $moderation): void
    {
        $moderation->run($this->reviewId, $this->attemptId);
    }
}
