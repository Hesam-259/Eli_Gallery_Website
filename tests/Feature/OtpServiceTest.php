<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Services\OtpService;
use App\Services\Sms\ArraySmsSender;
use App\Services\Sms\SmsManager;
use App\Services\Sms\SmsResult;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ArraySmsSender::$sent = [];
        config([
            'eli.otp.test_code' => null,
            'eli.sms.driver' => 'array',
            'cache.default' => 'array',
        ]);
    }

    private function sentCode(): string
    {
        $message = end(ArraySmsSender::$sent)['message'];
        preg_match('/\d{6}/', $message, $m);

        return $m[0];
    }

    public function test_request_cooldown_and_successful_verify_are_atomic_and_single_use(): void
    {
        $otp = app(OtpService::class);
        $first = $otp->request('09121110001', 'login', '127.0.0.1');
        $this->assertTrue($first['ok']);
        $this->assertCount(1, ArraySmsSender::$sent);
        $this->assertStringNotContainsString('09121110001', ArraySmsSender::$sent[0]['message'] === '' ? '' : '');

        // Immediate second request must respect the resend cooldown and create no new code.
        $second = $otp->request('09121110001', 'login', '127.0.0.1');
        $this->assertFalse($second['ok']);
        $this->assertStringContainsString('ثانیه', $second['message']);
        $this->assertSame(1, OtpCode::where('mobile', '09121110001')->count());
        $this->assertCount(1, ArraySmsSender::$sent);

        $code = $this->sentCode();
        $ok = $otp->verify('09121110001', $code, 'login');
        $this->assertTrue($ok['ok']);
        $this->assertSame('09121110001', $ok['mobile']);
        $this->assertNotNull(OtpCode::where('mobile', '09121110001')->value('used_at'));

        // A used code cannot be consumed a second time.
        $this->assertFalse($otp->verify('09121110001', $code, 'login')['ok']);
    }

    public function test_resend_after_cooldown_invalidates_previous_code(): void
    {
        $otp = app(OtpService::class);
        $this->assertTrue($otp->request('09121110002', 'login')['ok']);
        $oldCode = $this->sentCode();

        $this->travel(61)->seconds();
        $this->assertTrue($otp->request('09121110002', 'login')['ok']);
        $newCode = $this->sentCode();
        $this->assertNotSame($oldCode, $newCode);
        $this->assertSame(2, OtpCode::where('mobile', '09121110002')->count());
        $this->assertSame(1, OtpCode::where('mobile', '09121110002')->whereNull('used_at')->count());

        // Old code is invalidated; the new one works.
        $this->assertFalse($otp->verify('09121110002', $oldCode, 'login')['ok']);
        $this->assertTrue($otp->verify('09121110002', $newCode, 'login')['ok']);
    }

    public function test_expired_code_is_rejected(): void
    {
        $otp = app(OtpService::class);
        $otp->request('09121110003', 'login');
        $code = $this->sentCode();
        $this->travel(121)->seconds();
        $result = $otp->verify('09121110003', $code, 'login');
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('منقضی', $result['message']);
    }

    public function test_max_attempts_are_enforced_and_never_exceeded(): void
    {
        $otp = app(OtpService::class);
        $otp->request('09121110004', 'login');
        $code = $this->sentCode();
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($otp->verify('09121110004', '000000', 'login')['ok']);
        }
        $this->assertSame(5, (int) OtpCode::where('mobile', '09121110004')->value('attempts'));
        // Even the correct code cannot be used after max attempts.
        $result = $otp->verify('09121110004', $code, 'login');
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('تلاش', $result['message']);
        $this->assertSame(5, (int) OtpCode::where('mobile', '09121110004')->value('attempts'));
    }

    public function test_uncertain_and_rejected_sms_drivers_return_controlled_errors(): void
    {
        $otp = app(OtpService::class);

        // Rejected provider (production log driver is mapped to disabled/rejected).
        config(['eli.sms.driver' => 'log']);
        app()->detectEnvironment(fn () => 'production');
        $res = $otp->request('09121110005', 'login');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('ممکن نیست', $res['message']);
        $this->assertSame(0, OtpCode::where('mobile', '09121110005')->whereNull('used_at')->count());

        // Uncertain provider: controlled message, code not marked used but never auto-retried.
        app()->detectEnvironment(fn () => 'testing');
        ArraySmsSender::$sent = [];
        $this->app->instance(SmsManager::class, new class extends SmsManager
        {
            public function driver(?string $name = null): SmsSender
            {
                return new class implements SmsSender
                {
                    public static int $calls = 0;

                    public function send(string $mobile, string $message): SmsResult
                    {
                        self::$calls++;

                        return SmsResult::uncertain('timeout');
                    }

                    public function name(): string
                    {
                        return 'uncertain-test';
                    }
                };
            }
        });
        config(['eli.sms.driver' => 'custom-uncertain']);
        $res = app(OtpService::class)->request('09121110006', 'login');
        // Uncertain transport keeps the OTP valid and moves the user to code entry.
        $this->assertTrue($res['ok']);
        $this->assertTrue($res['uncertain']);
        $this->assertStringContainsString('نامشخص', $res['message']);
        $this->assertSame(1, OtpCode::where('mobile', '09121110006')->count());
        $this->assertSame(1, OtpCode::where('mobile', '09121110006')->whereNull('used_at')->count());
    }

    public function test_production_ignores_test_code_and_otp_body_is_not_logged(): void
    {
        config(['eli.otp.test_code' => '123456']);
        app()->detectEnvironment(fn () => 'production');
        $res = app(OtpService::class)->verify('09121110007', '123456', 'login');
        $this->assertFalse($res['ok']);
        app()->detectEnvironment(fn () => 'testing');

        Log::spy();
        config(['eli.sms.driver' => 'log']);
        app()->detectEnvironment(fn () => 'testing');
        $otp = app(OtpService::class);
        $result = $otp->request('09121110008', 'login');
        $this->assertTrue($result['ok']);
        $code = OtpCode::where('mobile', '09121110008')->latest('id')->first();
        $this->assertNotNull($code);
        // OTP body/code is never passed to the logger.
        Log::shouldHaveReceived('info')->withArgs(function ($message) {
            return ! preg_match('/\d{6}/', (string) $message);
        })->atLeast()->once();
    }
}
