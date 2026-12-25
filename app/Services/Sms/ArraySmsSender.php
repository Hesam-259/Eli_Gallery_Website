<?php

namespace App\Services\Sms;

class ArraySmsSender implements OtpSmsSender, SmsSender
{
    public static array $sent = [];

    public function send(string $mobile, string $message): SmsResult
    {
        self::$sent[] = ['mobile' => $mobile, 'message' => $message];

        return SmsResult::accepted();
    }

    public function sendOtp(string $mobile, string $code): SmsResult
    {
        self::$sent[] = ['mobile' => $mobile, 'message' => 'OTP:'.$code];

        return SmsResult::accepted();
    }

    public function name(): string
    {
        return 'array';
    }
}
