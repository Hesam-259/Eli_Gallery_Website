<?php

namespace App\Services\Sms;

/**
 * Optional capability for providers that support a dedicated OTP / pattern
 * endpoint. OTP traffic must never share the promotional bulk path.
 */
interface OtpSmsSender
{
    public function sendOtp(string $mobile, string $code): SmsResult;
}
