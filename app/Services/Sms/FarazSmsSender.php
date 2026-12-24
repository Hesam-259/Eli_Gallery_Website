<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class FarazSmsSender implements SmsSender
{
    public function __construct(private array $config) {}

    public function send(string $mobile, string $message): SmsResult
    {
        $key = $this->config['api_key'] ?? null;
        if (! $key) {
            return SmsResult::rejected('FarazSMS API key is not configured');
        }
        try {
            $response = Http::connectTimeout(5)->timeout(10)->withHeaders(['Api-Key' => $key])->post(
                'https://api.farazsms.com/api/send/simple',
                ['to' => $mobile, 'message' => $message, 'from' => $this->config['sender'] ?? '']
            );
        } catch (ConnectionException $e) {
            return SmsResult::uncertain('FarazSMS connection/timeout: '.$e->getMessage());
        } catch (\Throwable $e) {
            return SmsResult::uncertain('FarazSMS transport error: '.$e->getMessage());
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

        // Official simple-send API returns a JSON envelope with a status/code field.
        $status = $body['status'] ?? $body['code'] ?? null;
        if ($status === null) {
            return SmsResult::uncertain('FarazSMS response missing status/code');
        }
        if (in_array($status, [200, '200', 1, '1', true, 'success', 'ok', 'OK'], true)) {
            if (($body['success'] ?? true) === false) {
                return SmsResult::rejected('FarazSMS reported failure');
            }

            return SmsResult::accepted();
        }
        if (is_numeric($status)) {
            $code = (int) $status;
            if ($code >= 400 && $code < 500 && $code !== 408 && $code !== 429) {
                return SmsResult::rejected('FarazSMS status '.$code);
            }
        }

        return SmsResult::uncertain('FarazSMS unexpected status');
    }

    public function name(): string
    {
        return 'farazsms';
    }
}
