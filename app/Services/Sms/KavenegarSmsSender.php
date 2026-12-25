<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Kavenegar REST sender.
 *
 * Docs: https://kavenegar.com/rest.html
 *  - Bulk SMS:     POST /v1/{API-KEY}/sms/send.json
 *  - OTP (Verify): POST /v1/{API-KEY}/verify/lookup.json
 *                  params: receptor, token, template
 *
 * API key is part of the URL path, so raw exception messages are never stored
 * or returned; all errors are sanitized and the key is redacted.
 */
class KavenegarSmsSender implements OtpSmsSender, SmsSender
{
    public function __construct(private array $config) {}

    public function send(string $mobile, string $message): SmsResult
    {
        $key = $this->config['api_key'] ?? null;
        if (! $key) {
            return SmsResult::rejected('Kavenegar API key is not configured');
        }
        try {
            $response = Http::connectTimeout(5)->timeout(10)->asForm()->post(
                $this->url($key, 'sms/send.json'),
                ['receptor' => $mobile, 'message' => $message, 'sender' => $this->config['sender'] ?? '']
            );
        } catch (ConnectionException) {
            return SmsResult::uncertain('Kavenegar connection/timeout');
        } catch (\Throwable) {
            return SmsResult::uncertain('Kavenegar transport error');
        }

        return $this->classifyResponse($response);
    }

    public function sendOtp(string $mobile, string $code): SmsResult
    {
        $key = $this->config['api_key'] ?? null;
        if (! $key) {
            return SmsResult::rejected('Kavenegar API key is not configured');
        }
        $template = trim((string) ($this->config['otp_template'] ?? ''));
        if ($template === '') {
            return SmsResult::rejected('Kavenegar OTP template is not configured');
        }
        try {
            $response = Http::connectTimeout(5)->timeout(10)->asForm()->post(
                $this->url($key, 'verify/lookup.json'),
                ['receptor' => $mobile, 'token' => $code, 'template' => $template]
            );
        } catch (ConnectionException) {
            return SmsResult::uncertain('Kavenegar connection/timeout');
        } catch (\Throwable) {
            return SmsResult::uncertain('Kavenegar transport error');
        }

        return $this->classifyResponse($response);
    }

    private function url(string $key, string $path): string
    {
        return 'https://api.kavenegar.com/v1/'.rawurlencode($key).'/'.$path;
    }

    private function classifyResponse(Response $response): SmsResult
    {
        $http = $response->status();
        if ($http === 408 || $http === 429 || $http >= 500) {
            return SmsResult::uncertain('Kavenegar HTTP '.$http);
        }
        if ($http >= 400) {
            return SmsResult::rejected('Kavenegar HTTP '.$http);
        }

        $body = $response->json();
        if (! is_array($body)) {
            return SmsResult::uncertain('Kavenegar returned a non-JSON response');
        }
        $status = data_get($body, 'return.status');
        if (is_numeric($status)) {
            $code = (int) $status;
            if ($code === 200) {
                return SmsResult::accepted();
            }
            if ($code >= 400 && $code < 500 && $code !== 408 && $code !== 429) {
                return SmsResult::rejected('Kavenegar status '.$code.': '.$this->sanitize((string) data_get($body, 'return.message', '')));
            }

            return SmsResult::uncertain('Kavenegar status '.$code);
        }

        return SmsResult::uncertain('Kavenegar response missing return.status');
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
        return 'kavenegar';
    }
}
