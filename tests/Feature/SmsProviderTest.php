<?php

namespace Tests\Feature;

use App\Services\Sms\FarazSmsSender;
use App\Services\Sms\KavenegarSmsSender;
use App\Services\Sms\SmsManager;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsProviderTest extends TestCase
{
    public function test_kavenegar_classifies_accepted_rejected_and_uncertain_responses(): void
    {
        $sender = new KavenegarSmsSender(['api_key' => 'key', 'sender' => '1000']);
        $step = 0;
        Http::fake(function () use (&$step) {
            $step++;

            return match ($step) {
                1 => Http::response(['return' => ['status' => 200, 'message' => 'تایید شد']], 200),
                2 => Http::response(['return' => ['status' => 418, 'message' => 'invalid receptor']], 200),
                3 => Http::response(['return' => ['status' => 200]], 500),
                4 => Http::response('not json', 200),
                5 => Http::response(['return' => ['status' => 500]], 200),
                6 => throw new ConnectionException('cURL error 28: Operation timed out'),
                7 => Http::response(['return' => ['status' => 200]], 200),
            };
        });

        $this->assertTrue($sender->send('09120000000', 'test')->isAccepted());
        $this->assertTrue($sender->send('09120000000', 'test')->isRejected());
        $this->assertTrue($sender->send('09120000000', 'test')->isUncertain());
        $this->assertTrue($sender->send('09120000000', 'test')->isUncertain());
        $this->assertTrue($sender->send('09120000000', 'test')->isUncertain());
        $timeout = $sender->send('09120000000', 'test');
        $this->assertTrue($timeout->isUncertain());
        $this->assertStringContainsString('timeout', (string) $timeout->reason);
        $this->assertSame(6, $step);

        $noKey = new KavenegarSmsSender(['api_key' => null]);
        $this->assertTrue($noKey->send('09120000000', 'test')->isRejected());
    }

    public function test_farazsms_uses_official_api_and_classifies_responses_strictly(): void
    {
        $sender = new FarazSmsSender(['api_key' => 'key', 'sender' => '90008361']);
        $step = 0;
        Http::fake(function () use (&$step) {
            $step++;

            return match ($step) {
                1 => Http::response(['status' => 'success', 'data' => ['id' => 1], 'message' => 'queued'], 201),
                2 => Http::response(['status' => 'error', 'message' => 'insufficient balance'], 200),
                3 => Http::response('', 401),
                4 => Http::response('', 502),
                5 => Http::response('<html>ok</html>', 200),
                6 => Http::response(['data' => []], 200),
                7 => throw new ConnectionException('timeout'),
            };
        });

        $this->assertTrue($sender->send('09120000000', 'test')->isAccepted());
        $this->assertTrue($sender->send('09120000000', 'test')->isRejected());
        $this->assertTrue($sender->send('09120000000', 'test')->isRejected());
        $this->assertTrue($sender->send('09120000000', 'test')->isUncertain());
        $this->assertTrue($sender->send('09120000000', 'test')->isUncertain());
        $this->assertTrue($sender->send('09120000000', 'test')->isUncertain());
        $this->assertTrue($sender->send('09120000000', 'test')->isUncertain());
        $this->assertSame(7, $step);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/simple'
                && $request->hasHeader('Api-Key', 'key')
                && $request['text'] === 'test'
                && $request['recipients'] === ['09120000000']
                && $request['line_number'] === '90008361'
                && $request['number_format'] === 'english';
        });

        $noKey = new FarazSmsSender(['api_key' => null]);
        $this->assertTrue($noKey->send('09120000000', 'test')->isRejected());
    }

    public function test_production_disables_log_and_array_drivers_without_throwing(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config(['eli.sms.driver' => 'log']);
        $result = app(SmsManager::class)->driver()->send('09120000000', 'test');
        $this->assertTrue($result->isRejected());
        $this->assertStringContainsString('disabled in production', (string) $result->reason);

        config(['eli.sms.driver' => 'array']);
        $result = app(SmsManager::class)->driver()->send('09120000000', 'test');
        $this->assertTrue($result->isRejected());
    }
}
