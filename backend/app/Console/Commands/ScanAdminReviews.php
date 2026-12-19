<?php

namespace App\Console\Commands;

use App\Services\Admin\AdminAiUsage;
use App\Services\Admin\ReviewModeration;
use Illuminate\Console\Command;

class ScanAdminReviews extends Command
{
    protected $signature = 'admin:scan-reviews';
    protected $description = 'Queue eligible reviews for Admin AI moderation and prune usage logs';

    public function handle(ReviewModeration $moderation, AdminAiUsage $usage): void
    {
        $usage->prune();
        $moderation->scan();
    }
}
