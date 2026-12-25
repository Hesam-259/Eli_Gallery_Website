<?php

namespace App\Services\Sms;

class DisabledSmsSender implements OtpSmsSender, SmsSender
{
    public function __construct(private string $configured) {}

    public function send(string $mobile, string $message): SmsResult
    {
        return SmsResult::rejected('SMS driver "'.$this->configured.'" is disabled in production; configure a real provider.');
    }

    public function sendOtp(string $mobile, string $code): SmsResult
    {
        return $this->send($mobile, '');
    }

    public function name(): string
    {
        return 'disabled';
    }
}
