<?php

namespace App\Services\Sms;

class SmsManager
{
    public function driver(?string $name = null): SmsSender
    {
        $name = $name ?: (string) config('eli.sms.driver', 'log');

        if (app()->environment('production') && in_array($name, ['log', 'array', 'disabled'], true)) {
            return new DisabledSmsSender($name);
        }

        return match ($name) {
            'array' => new ArraySmsSender,
            'kavenegar' => new KavenegarSmsSender(config('eli.sms.kavenegar', [])),
            'farazsms' => new FarazSmsSender(config('eli.sms.farazsms', [])),
            'log' => new LogSmsSender,
            default => new DisabledSmsSender($name),
        };
    }
}
