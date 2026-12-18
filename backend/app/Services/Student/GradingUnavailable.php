<?php

namespace App\Services\Student;

use RuntimeException;

final class GradingUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly bool $retryable = false)
    {
        parent::__construct($reason);
    }
}
