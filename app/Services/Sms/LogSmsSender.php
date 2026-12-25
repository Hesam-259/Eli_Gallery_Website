<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

class LogSmsSender implements OtpSmsSender, SmsSender
{
    public function send(string $mobile, string $message): SmsResult
    {
        // Never log the message body: it can contain OTP codes.
        Log::info('SMS (log driver) to '.substr($mobile, 0, 4).'***'.substr($mobile, -3).' — body hidden.');

        // Development/test only: log driver simulates delivery. It is disabled in production.
        return SmsResult::accepted();
    }

    public function sendOtp(string $mobile, string $code): SmsResult
    {
        // Never log OTP codes; the log driver only reports that a code would be sent.
        Log::info('OTP SMS (log driver) to '.substr($mobile, 0, 4).'***'.substr($mobile, -3).' — code hidden.');

        return SmsResult::accepted();
    }

    public function name(): string
    {
        return 'log';
    }
}
