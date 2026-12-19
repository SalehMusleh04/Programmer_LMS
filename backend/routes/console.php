<?php

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schedule;

// The separate React app uses "artisan serve" directly. Composer's dev script
// already starts a listener, and deployed environments manage their own workers.
Event::listen(CommandStarting::class, function (CommandStarting $event) {
    if ($event->command !== 'serve' || ! app()->environment('local')
        || config('queue.default') !== 'database' || ! config('queue.listen_on_serve')
        || getenv('COMPOSER_DEV_MODE') !== false) {
        return;
    }

    $listener = Process::path(base_path())->forever()->quietly()->start([
        PHP_BINARY, base_path('artisan'), 'queue:listen', 'database',
        '--sleep=2', '--tries=1', '--timeout=75',
    ]);
    app()->terminating(fn () => $listener->stop());
    $event->output->writeln('<info>Local database queue listener started with the API.</info>');
});

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('admin:scan-reviews')->everyMinute()->withoutOverlapping(5);
