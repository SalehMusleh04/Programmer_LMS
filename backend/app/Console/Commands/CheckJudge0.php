<?php

namespace App\Console\Commands;

use App\Services\Student\GradingUnavailable;
use App\Services\Student\Judge0Client;
use Illuminate\Console\Command;

class CheckJudge0 extends Command
{
    protected $signature = 'judge0:check {--smoke : Run a synthetic Python batch on the local Judge0 instance}';

    protected $description = 'Verify the local Judge0 connection and isolation settings';

    public function handle(Judge0Client $judge): int
    {
        try {
            if (! $this->option('smoke')) {
                $judge->check();
                $this->info('Judge0 configuration verified.');

                return self::SUCCESS;
            }
            $code = 'print(int(input()) + 1)';
            $tokens = $judge->submit('python', $code, $code, [['stdin' => '1'], ['stdin' => '4']]);
            for ($i = 0; $i < 20; $i++) {
                sleep(1);
                $rows = $judge->results($tokens);
                if ($rows === null) {
                    continue;
                }
                if (array_column($rows, 'status') === [3, 3, 3, 3]
                    && array_map('trim', array_column($rows, 'output')) === ['2', '5', '2', '5']) {
                    $this->info('Judge0 isolated Python batch passed.');

                    return self::SUCCESS;
                }
                throw new GradingUnavailable('unexpected_smoke_result');
            }
            throw new GradingUnavailable('judge_timeout');
        } catch (GradingUnavailable $error) {
            $this->error($error->reason);

            return self::FAILURE;
        }
    }
}
