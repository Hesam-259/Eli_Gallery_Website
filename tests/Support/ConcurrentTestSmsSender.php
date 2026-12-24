<?php

namespace Tests\Support;

use App\Services\Sms\SmsResult;
use App\Services\Sms\SmsSender;

/**
 * File-backed SMS sender for multi-process concurrency tests.
 */
class ConcurrentTestSmsSender implements SmsSender
{
    public function __construct(private string $logFile, private int $delayMs = 0) {}

    public function send(string $mobile, string $message): SmsResult
    {
        file_put_contents($this->logFile, $mobile.PHP_EOL, FILE_APPEND | LOCK_EX);
        if ($this->delayMs > 0) {
            usleep($this->delayMs * 1000);
        }

        return SmsResult::accepted();
    }

    public function name(): string
    {
        return 'concurrent-test';
    }
}
