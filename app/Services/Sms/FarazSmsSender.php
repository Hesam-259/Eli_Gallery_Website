<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Official FarazSMS (IranPayamak) REST API sender.
 *
 * Docs:
 *  - Simple (bulk / announcements): https://docs.farazsms.com/en/service/post-ws-v1-sms-simple
 *  - Pattern (OTP / verification, instant and never queued):
 *    https://docs.farazsms.com/en/service/post-ws-v1-sms-pattern
 *
 * Base URL: https://api.iranpayamak.com — auth header: Api-Key
 * Pattern body: { code, recipient, attributes: { <var>: <value> }, line_number, number_format: "english" }
 * Simple body: { text, recipients: [...], line_number, number_format: "english" }
 * Response: { status: "success" | "error", data: ..., message: ... }
 *
 * OTP always uses the pattern endpoint; promotional campaigns use the simple
 * endpoint. The two paths are kept strictly separate.
 */
class FarazSmsSender implements OtpSmsSender, SmsSender
{
    public function __construct(private array $config) {}

    public function send(string $mobile, string $message): SmsResult
    {
        $key = $this->config['api_key'] ?? null;
        if (! $key) {
            return SmsResult::rejected('FarazSMS API key is not configured');
        }

        $base = rtrim((string) ($this->config['base_url'] ?? 'https://api.iranpayamak.com'), '/');
        $line = (string) ($this->config['sender'] ?? $this->config['line_number'] ?? '');

        try {
            $response = $this->client($key)->post($base.'/ws/v1/sms/simple', [
                'text' => $message,
                'recipients' => [$mobile],
                'line_number' => $line,
                'number_format' => 'english',
            ]);
        } catch (ConnectionException) {
            return SmsResult::uncertain('FarazSMS connection/timeout');
        } catch (\Throwable) {
            return SmsResult::uncertain('FarazSMS transport error');
        }

        return $this->classifyResponse($response);
    }

    public function sendOtp(string $mobile, string $code): SmsResult
    {
        $key = $this->config['api_key'] ?? null;
        if (! $key) {
            return SmsResult::rejected('FarazSMS API key is not configured');
        }
        $pattern = trim((string) ($this->config['otp_pattern'] ?? ''));
        if ($pattern === '') {
            return SmsResult::rejected('FarazSMS OTP pattern code is not configured');
        }
        $var = trim((string) ($this->config['otp_pattern_var'] ?? 'code')) ?: 'code';

        $base = rtrim((string) ($this->config['base_url'] ?? 'https://api.iranpayamak.com'), '/');
        $line = (string) ($this->config['sender'] ?? $this->config['line_number'] ?? '');

        try {
            $response = $this->client($key)->post($base.'/ws/v1/sms/pattern', [
                'code' => $pattern,
                'recipient' => $mobile,
                'attributes' => [$var => $code],
                'line_number' => $line,
                'number_format' => 'english',
            ]);
        } catch (ConnectionException) {
            return SmsResult::uncertain('FarazSMS connection/timeout');
        } catch (\Throwable) {
            return SmsResult::uncertain('FarazSMS transport error');
        }

        return $this->classifyResponse($response);
    }

    private function client(string $key)
    {
        return Http::connectTimeout(5)
            ->timeout((int) ($this->config['timeout'] ?? 10))
            ->acceptJson()
            ->withHeaders(['Api-Key' => $key]);
    }

    private function classifyResponse(Response $response): SmsResult
    {
        $http = $response->status();
        if ($http === 408 || $http === 429 || $http >= 500) {
            return SmsResult::uncertain('FarazSMS HTTP '.$http);
        }
        if ($http >= 400) {
            return SmsResult::rejected('FarazSMS HTTP '.$http);
        }

        $body = $response->json();
        if (! is_array($body)) {
            return SmsResult::uncertain('FarazSMS returned a non-JSON response');
        }

        $status = $body['status'] ?? null;
        if ($status === 'success') {
            return SmsResult::accepted();
        }
        if ($status === 'error') {
            // The provider explicitly answered with an error: the message was not accepted.
            return SmsResult::rejected('FarazSMS rejected: '.$this->sanitize((string) ($body['message'] ?? 'error')));
        }

        return SmsResult::uncertain('FarazSMS response missing status');
    }

    private function sanitize(string $text): string
    {
        $key = (string) ($this->config['api_key'] ?? '');
        if ($key !== '') {
            $text = str_replace($key, '***', $text);
        }

        return mb_substr(trim($text), 0, 120);
    }

    public function name(): string
    {
        return 'farazsms';
    }
}
