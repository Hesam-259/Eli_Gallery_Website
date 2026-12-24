<?php

namespace Tests\Support;

use App\Services\Sms\SmsSender;
use Illuminate\Http\Client\ConnectionException;

class FlakySmsSender implements SmsSender
{
    public static int $calls = 0;

    public static string $mode = 'transient';

    public static function reset(string $mode): void
    {
        self::$calls = 0;
        self::$mode = $mode;
    }

    public function send(string $mobile, string $message): bool
    {
        self::$calls++;
        if (self::$mode === 'transient' && self::$calls === 1) {
            throw new ConnectionException('timeout');
        }
        if (self::$mode === 'permanent') {
            throw new \RuntimeException('provider rejected');
        }

        return true;
    }

    public function name(): string
    {
        return 'flaky-test';
    }
}
