<?php

namespace Tests\Support;

use App\Services\Sms\SmsManager;
use App\Services\Sms\SmsSender;

class ConcurrentTestSmsManager extends SmsManager
{
    public function __construct(private string $logFile = '', private int $delayMs = 0) {}

    public function driver(?string $name = null): SmsSender
    {
        return new ConcurrentTestSmsSender($this->logFile, $this->delayMs);
    }
}
