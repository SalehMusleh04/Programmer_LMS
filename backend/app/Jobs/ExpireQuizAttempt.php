<?php

namespace App\Jobs;

use App\Services\Student\QuizAttemptService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireQuizAttempt implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $attemptId) {}

    public function handle(QuizAttemptService $attempts): void
    {
        $attempts->expireIfDue($this->attemptId);
    }
}
