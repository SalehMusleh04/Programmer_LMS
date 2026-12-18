<?php

namespace App\Jobs;

use App\Services\Student\QuizGrader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class GradeQuizAttempt implements ShouldQueue
{
    use Queueable;

    // Releases while polling Judge0 count as attempts. Bound failures separately.
    public int $tries = 7000;

    public int $maxExceptions = 3;

    public int $timeout = 45;

    public int $backoff = 10;

    public function __construct(public int $attemptId)
    {
        $this->onConnection('database');
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping("grade:$this->attemptId"))->releaseAfter(3)->expireAfter(75)];
    }

    public function handle(QuizGrader $grader): void
    {
        $delay = $grader->advance($this->attemptId);
        if ($delay !== null) {
            $this->release($delay);
        }
    }
}
