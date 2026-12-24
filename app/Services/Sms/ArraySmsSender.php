<?php

namespace App\Services\Sms;

class ArraySmsSender implements SmsSender
{
    public static array $sent = [];

    public function send(string $mobile, string $message): SmsResult
    {
        self::$sent[] = ['mobile' => $mobile, 'message' => $message];

        return SmsResult::accepted();
    }

    public function name(): string
    {
        return 'array';
    }
}
