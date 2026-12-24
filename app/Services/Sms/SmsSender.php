<?php

namespace App\Services\Sms;

interface SmsSender
{
    /**
     * Send an SMS and classify the provider outcome as accepted/rejected/uncertain.
     */
    public function send(string $mobile, string $message): SmsResult;

    public function name(): string;
}
