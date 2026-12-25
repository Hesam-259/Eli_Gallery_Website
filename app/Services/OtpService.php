<?php

namespace App\Services;

use App\Models\LoginEvent;
use App\Models\OtpCode;
use App\Models\User;
use App\Support\Persian;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class OtpService
{
    public function __construct(private Sms\SmsManager $sms) {}

    /**
     * Create and send an OTP. Returns [ok, message].
     *
     * Creation, cooldown and invalidation are serialized per mobile+purpose,
     * inside a transaction. This also covers the case where no OTP row exists
     * yet, because a data row lock alone cannot lock a missing row.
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

        $key = 'eli:otp-request:'.sha1($normalized.'|'.$purpose);
        $driver = DB::connection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $got = DB::selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$key]);
            if ((int) ($got->acquired ?? 0) !== 1) {
                return ['ok' => false, 'message' => 'درخواست هم‌زمان دیگری در حال انجام است. لطفا چند ثانیه دیگر تلاش کنید.', 'expires_at' => null];
            }
            try {
                return $this->createAndSend($normalized, $purpose, $ip, $cfg, $mobileKey, $ipKey);
            } finally {
                DB::select('SELECT RELEASE_LOCK(?)', [$key]);
            }
        }

        try {
            return Cache::lock('otp-request:'.$normalized.':'.$purpose, 30)->block(5, fn () => $this->createAndSend($normalized, $purpose, $ip, $cfg, $mobileKey, $ipKey));
        } catch (LockTimeoutException) {
            return ['ok' => false, 'message' => 'درخواست هم‌زمان دیگری در حال انجام است. لطفا چند ثانیه دیگر تلاش کنید.', 'expires_at' => null];
        }
    }

    /**
     * Runs while the per-mobile+purpose lock is held.
     */
    private function createAndSend(string $normalized, string $purpose, ?string $ip, array $cfg, string $mobileKey, string $ipKey): array
    {
        if (RateLimiter::tooManyAttempts($mobileKey, (int) $cfg['max_per_mobile_per_hour'], 3600)) {
            return ['ok' => false, 'message' => 'تعداد درخواست‌های این شماره زیاد است. لطفا بعدا تلاش کنید.', 'expires_at' => null];
        }

        // The IP quota is shared by every mobile number, so it needs its own
        // atomic check-and-hit lock independent of the per-mobile lock.
        try {
            $ipAllowed = Cache::lock('otp-ip-lock:'.sha1($ipKey), 5)->block(3, function () use ($ipKey, $cfg) {
                if (RateLimiter::tooManyAttempts($ipKey, (int) $cfg['max_per_ip_per_hour'], 3600)) {
                    return false;
                }
                RateLimiter::hit($ipKey, 3600);

                return true;
            });
        } catch (LockTimeoutException) {
            $ipAllowed = false;
        }
        if (! $ipAllowed) {
            return ['ok' => false, 'message' => 'تعداد درخواست‌ها از این شبکه زیاد است. لطفا بعدا تلاش کنید.', 'expires_at' => null];
        }

        $code = $this->generateCode();
        $record = DB::transaction(function () use ($normalized, $purpose, $ip, $cfg, $code) {
            // Only a row whose dispatch actually started blocks the resend cooldown.
            // A row created just before a crash (dispatched_at = null) is ignored
            // and cleaned up, so an unstarted send never locks the customer out.
            $last = OtpCode::where('mobile', $normalized)->where('purpose', $purpose)
                ->whereNotNull('dispatched_at')
                ->latest('id')->lockForUpdate()->first();
            if ($last && $last->dispatched_at && $last->dispatched_at->diffInSeconds(now(), true) < (int) $cfg['resend_cooldown']) {
                return null;
            }

            OtpCode::where('mobile', $normalized)->where('purpose', $purpose)
                ->whereNull('used_at')->update(['used_at' => now()]);

            return OtpCode::create([
                'mobile' => $normalized,
                'purpose' => $purpose,
                'code_hash' => Hash::make($code),
                'ip' => $ip,
                'expires_at' => now()->addSeconds((int) $cfg['ttl_seconds']),
                'created_at' => now(),
                'send_status' => 'created',
                'dispatched_at' => null,
            ]);
        });

        if (! $record) {
            $last = OtpCode::where('mobile', $normalized)->where('purpose', $purpose)
                ->whereNotNull('dispatched_at')->latest('id')->first();
            $wait = $last?->dispatched_at ? max(1, (int) $cfg['resend_cooldown'] - (int) $last->dispatched_at->diffInSeconds(now(), true)) : 1;

            return ['ok' => false, 'message' => 'لطفا '.$wait.' ثانیه دیگر دوباره تلاش کنید.', 'expires_at' => null];
        }

        RateLimiter::hit($mobileKey, 3600);

        // Mark the dispatch as started right before calling the provider. This is
        // the crash boundary: anything before this point is safe to retry.
        $record->forceFill(['dispatched_at' => now(), 'send_status' => 'sending'])->save();

        $message = 'کد ورود شما به الی گالری: '.$code.' (معتبر برای '.ceil($cfg['ttl_seconds'] / 60).' دقیقه)';
        try {
            $driver = $this->sms->driver();
            $result = $driver instanceof Sms\OtpSmsSender
                ? $driver->sendOtp($normalized, $code)
                : $driver->send($normalized, $message);
        } catch (\Throwable) {
            $result = Sms\SmsResult::uncertain('SMS transport exception');
        }

        if ($result->isUncertain()) {
            // The provider may have accepted the message. Keep the OTP valid and
            // move the user to the code-entry step instead of generating a new
            // code or retrying automatically.
            $record->forceFill(['send_status' => 'uncertain'])->save();

            return [
                'ok' => true,
                'uncertain' => true,
                'message' => 'وضعیت ارسال پیامک نامشخص است. اگر پیامک را دریافت کردید کد را وارد کنید؛ در غیر این صورت چند لحظه بعد دوباره تلاش کنید.',
                'expires_at' => $record->expires_at->toIso8601String(),
            ];
        }
        if (! $result->isAccepted()) {
            $record->forceFill(['used_at' => now(), 'send_status' => 'rejected'])->save();

            return ['ok' => false, 'message' => 'ارسال پیامک در حال حاضر ممکن نیست. لطفا بعدا تلاش کنید.', 'expires_at' => null];
        }

        $record->forceFill(['send_status' => 'accepted'])->save();

        return [
            'ok' => true,
            'uncertain' => false,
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
            DB::transaction(function () use ($normalized, $purpose) {
                OtpCode::where('mobile', $normalized)->where('purpose', $purpose)
                    ->whereNull('used_at')->update(['used_at' => now()]);
            });

            return ['ok' => true, 'message' => 'تایید شد (حالت آزمایشی).', 'mobile' => $normalized];
        }

        return DB::transaction(function () use ($normalized, $purpose, $code) {
            $record = OtpCode::where('mobile', $normalized)
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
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
        });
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
