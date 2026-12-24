<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

interface SmsSender
{
    /**
     * Send an SMS. Returns true only when the provider accepted the message.
     */
    public function send(string $mobile, string $message): bool;

    public function name(): string;
}

class LogSmsSender implements SmsSender
{
    public function send(string $mobile, string $message): bool
    {
        // Never log the message body: it can contain OTP codes.
        Log::info('SMS (log driver) to '.substr($mobile, 0, 4).'***'.substr($mobile, -3).' — body hidden.');

        return true;
    }

    public function name(): string
    {
        return 'log';
    }
}

class ArraySmsSender implements SmsSender
{
    public static array $sent = [];

    public function send(string $mobile, string $message): bool
    {
        self::$sent[] = ['mobile' => $mobile, 'message' => $message];

        return true;
    }

    public function name(): string
    {
        return 'array';
    }
}

class KavenegarSmsSender implements SmsSender
{
    public function __construct(private array $config)
    {
    }

    public function send(string $mobile, string $message): bool
    {
        $key = $this->config['api_key'] ?? null;
        if (! $key) {
            return false;
        }
        try {
            $response = Http::timeout(10)->asForm()->post(
                'https://api.kavenegar.com/v1/'.rawurlencode($key).'/sms/send.json',
                ['receptor' => $mobile, 'message' => $message, 'sender' => $this->config['sender'] ?? '']
            );

            return $response->successful() && ($response->json('return.status') ?? 0) == 200;
        } catch (\Throwable) {
            return false;
        }
    }

    public function name(): string
    {
        return 'kavenegar';
    }
}

class FarazSmsSender implements SmsSender
{
    public function __construct(private array $config)
    {
    }

    public function send(string $mobile, string $message): bool
    {
        $key = $this->config['api_key'] ?? null;
        if (! $key) {
            return false;
        }
        try {
            $response = Http::timeout(10)->withHeaders(['Api-Key' => $key])->post(
                'https://api.farazsms.com/api/send/simple',
                ['to' => $mobile, 'message' => $message, 'from' => $this->config['sender'] ?? '']
            );

            return $response->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    public function name(): string
    {
        return 'farazsms';
    }
}

class SmsManager
{
    public function driver(?string $name = null): SmsSender
    {
        $name = $name ?: (string) config('eli.sms.driver', 'log');

        if (app()->environment('production') && in_array($name, ['log', 'array'], true)) {
            throw new RuntimeException('The log/array SMS driver is disabled in production. Configure a real SMS provider.');
        }

        return match ($name) {
            'array' => new ArraySmsSender,
            'kavenegar' => new KavenegarSmsSender(config('eli.sms.kavenegar', [])),
            'farazsms' => new FarazSmsSender(config('eli.sms.farazsms', [])),
            default => new LogSmsSender,
        };
    }
}
