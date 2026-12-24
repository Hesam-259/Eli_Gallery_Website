<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class KavenegarSmsSender implements SmsSender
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
                'https://api.kavenegar.com/v1/'.rawurlencode($key).'/sms/send.json',
                ['receptor' => $mobile, 'message' => $message, 'sender' => $this->config['sender'] ?? '']
            );
        } catch (ConnectionException $e) {
            return SmsResult::uncertain('Kavenegar connection/timeout: '.$e->getMessage());
        } catch (\Throwable $e) {
            return SmsResult::uncertain('Kavenegar transport error: '.$e->getMessage());
        }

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
                return SmsResult::rejected('Kavenegar status '.$code.': '.(string) data_get($body, 'return.message', ''));
            }

            return SmsResult::uncertain('Kavenegar status '.$code);
        }

        return SmsResult::uncertain('Kavenegar response missing return.status');
    }

    public function name(): string
    {
        return 'kavenegar';
    }
}
