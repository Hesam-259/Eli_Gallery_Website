<?php

namespace App\Services;

use App\Models\LoginEvent;
use App\Models\OtpCode;
use App\Models\User;
use App\Support\Persian;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

class OtpService
{
    public function __construct(private Sms\SmsManager $sms)
    {
    }

    /**
     * Create and send an OTP. Returns [ok, message].
     *
     * @return array{ok:bool, message:string, expires_at:?string}
     */
    public function request(?string $mobile, string $purpose = 'login', ?string $ip = null): array
    {
        $normalized = Persian::mobile($mobile);
        if (! $normalized) {
            return ['ok' => false, 'message' => 'شماره موبایل معتبر نیست. نمونه درست: ۰۹۱۲۳۴۵۶۷۸۹', 'expires_at' => null];
        }

        $cfg = config('eli.otp');

        $mobileKey = 'otp-mobile:'.$normalized;
        $ipKey = 'otp-ip:'.($ip ?: 'none');
        if (RateLimiter::tooManyAttempts($mobileKey, (int) $cfg['max_per_mobile_per_hour'], 3600)) {
            return ['ok' => false, 'message' => 'تعداد درخواست‌های این شماره زیاد است. لطفا بعدا تلاش کنید.', 'expires_at' => null];
        }
        if (RateLimiter::tooManyAttempts($ipKey, (int) $cfg['max_per_ip_per_hour'], 3600)) {
            return ['ok' => false, 'message' => 'تعداد درخواست‌ها از این شبکه زیاد است. لطفا بعدا تلاش کنید.', 'expires_at' => null];
        }

        $last = OtpCode::where('mobile', $normalized)->where('purpose', $purpose)->latest('id')->first();
        if ($last && $last->created_at && $last->created_at->diffInSeconds(now(), true) < (int) $cfg['resend_cooldown']) {
            $wait = (int) $cfg['resend_cooldown'] - (int) $last->created_at->diffInSeconds(now(), true);

            return ['ok' => false, 'message' => 'لطفا '.$wait.' ثانیه دیگر دوباره تلاش کنید.', 'expires_at' => null];
        }

        // Invalidate earlier codes of this purpose
        OtpCode::where('mobile', $normalized)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);

        $code = $this->generateCode();
        $record = OtpCode::create([
            'mobile' => $normalized,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'ip' => $ip,
            'expires_at' => now()->addSeconds((int) $cfg['ttl_seconds']),
            'created_at' => now(),
        ]);

        RateLimiter::hit($mobileKey, 3600);
        RateLimiter::hit($ipKey, 3600);

        $message = 'کد ورود شما به الی گالری: '.$code.' (معتبر برای '.ceil($cfg['ttl_seconds'] / 60).' دقیقه)';
        $sent = $this->sms->driver()->send($normalized, $message);

        if (! $sent) {
            return ['ok' => false, 'message' => 'ارسال پیامک در حال حاضر ممکن نیست. لطفا بعدا تلاش کنید.', 'expires_at' => null];
        }

        return [
            'ok' => true,
            'message' => 'کد تایید به شماره '.Persian::maskMobile($normalized).' ارسال شد.',
            'expires_at' => $record->expires_at->toIso8601String(),
        ];
    }

    public function verify(?string $mobile, ?string $code, string $purpose = 'login'): array
    {
        $normalized = Persian::mobile($mobile);
        $code = Persian::toLatinDigits((string) $code);
        if (! $normalized || ! preg_match('/^\d{'.config('eli.otp.length').'}$/', $code)) {
            return ['ok' => false, 'message' => 'کد تایید نامعتبر است.'];
        }

        // Controlled test driver: only outside production and only when explicitly configured.
        $testCode = config('eli.otp.test_code');
        if (! app()->environment('production') && $testCode && hash_equals((string) $testCode, $code)) {
            OtpCode::where('mobile', $normalized)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);

            return ['ok' => true, 'message' => 'تایید شد (حالت آزمایشی).', 'mobile' => $normalized];
        }

        $record = OtpCode::where('mobile', $normalized)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if (! $record) {
            return ['ok' => false, 'message' => 'کدی یافت نشد. لطفا کد جدید دریافت کنید.'];
        }
        if ($record->expires_at->isPast()) {
            return ['ok' => false, 'message' => 'کد منقضی شده است. لطفا کد جدید دریافت کنید.'];
        }
        if ($record->attempts >= (int) config('eli.otp.max_attempts')) {
            return ['ok' => false, 'message' => 'تعداد تلاش‌ها بیش از حد مجاز است. لطفا کد جدید دریافت کنید.'];
        }

        if (! Hash::check($code, $record->code_hash)) {
            $record->increment('attempts');

            return ['ok' => false, 'message' => 'کد وارد شده درست نیست.'];
        }

        $record->update(['used_at' => now()]);

        return ['ok' => true, 'message' => 'تایید شد.', 'mobile' => $normalized];
    }

    private function generateCode(): string
    {
        $length = (int) config('eli.otp.length');
        $max = (10 ** $length) - 1;

        return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }

    public function logEvent(?User $user, ?string $identifier, bool $success, string $event = 'login', ?string $ip = null): void
    {
        try {
            LoginEvent::create([
                'user_id' => $user?->id,
                'identifier' => $identifier,
                'ip' => $ip ?? request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 250),
                'success' => $success,
                'event' => $event,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Logging must never break authentication.
        }
    }
}
