<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Official FarazSMS (IranPayamak) REST API sender.
 *
 * Docs: https://docs.farazsms.com/en/service/post-ws-v1-sms-simple
 * Base URL: https://api.iranpayamak.com — auth header: Api-Key
 * Body: { text, recipients: [...], line_number, number_format: "english" }
 * Response: { status: "success" | "error", data: ..., message: ... }
 *
 * Note: the simple endpoint is queued/moderated and suited to announcements;
 * the official docs recommend the pattern endpoint for instant OTP delivery.
 */
class FarazSmsSender implements SmsSender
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
            $response = Http::connectTimeout(5)
                ->timeout((int) ($this->config['timeout'] ?? 10))
                ->acceptJson()
                ->withHeaders(['Api-Key' => $key])
                ->post($base.'/ws/v1/sms/simple', [
                    'text' => $message,
                    'recipients' => [$mobile],
                    'line_number' => $line,
                    'number_format' => 'english',
                ]);
        } catch (ConnectionException $e) {
            return SmsResult::uncertain('FarazSMS connection/timeout');
        } catch (\Throwable $e) {
            return SmsResult::uncertain('FarazSMS transport error');
        }

        return $this->classifyResponse($response);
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
            return SmsResult::rejected('FarazSMS rejected: '.mb_substr((string) ($body['message'] ?? 'error'), 0, 120));
        }

        return SmsResult::uncertain('FarazSMS response missing status');
    }

    public function name(): string
    {
        return 'farazsms';
    }
}
