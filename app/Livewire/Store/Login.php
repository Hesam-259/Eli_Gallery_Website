<?php

namespace App\Livewire\Store;

use App\Models\CustomerProfile;
use App\Models\Referral;
use App\Models\User;
use App\Services\CartService;
use App\Services\OtpService;
use App\Support\Persian;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.store')]
class Login extends Component
{
    public string $mobile = '';

    public string $code = '';

    public string $step = 'mobile';

    public string $devHint = '';

    public function requestCode(OtpService $otp): void
    {
        $this->resetErrorBag();
        $result = $otp->request($this->mobile, 'login', request()->ip());
        if (! $result['ok']) {
            $this->addError('mobile', $result['message']);

            return;
        }
        $this->mobile = Persian::mobile($this->mobile) ?? $this->mobile;
        $this->step = 'otp';
        $this->devHint = (! app()->environment('production') && config('eli.otp.test_code'))
            ? 'حالت آزمایشی: کد '.config('eli.otp.test_code').' پذیرفته می‌شود.' : '';
        $this->dispatch('toast', message: $result['message'], type: 'success');
    }

    public function verify(OtpService $otp, CartService $carts): void
    {
        $this->resetErrorBag();
        $result = $otp->verify($this->mobile, $this->code, 'login');
        if (! $result['ok']) {
            $this->addError('code', $result['message']);
            $otp->logEvent(null, Persian::mobile($this->mobile), false, 'customer_otp_failed', request()->ip());

            return;
        }

        $mobile = $result['mobile'];
        $user = User::where('mobile', $mobile)->first();
        $isNew = false;
        if (! $user) {
            $user = User::create(['mobile' => $mobile, 'mobile_verified_at' => now(), 'is_active' => true]);
            $isNew = true;
        }
        if (! $user->is_active) {
            $this->addError('code', 'حساب شما غیرفعال شده است. با پشتیبانی تماس بگیرید.');

            return;
        }
        if ($user->is_admin) {
            // Administrators must use the dedicated admin login (password based).
            $this->addError('code', 'این شماره متعلق به حساب مدیر است. از صفحه ورود مدیریت استفاده کنید.');

            return;
        }

        $user->forceFill(['mobile_verified_at' => $user->mobile_verified_at ?? now()])->save();
        $profile = $user->ensureProfile();

        // Referral handling: only for new accounts, never self-referral.
        if ($isNew && ($refCode = session('ref_code'))) {
            $referrer = CustomerProfile::where('referral_code', $refCode)->where('user_id', '!=', $user->id)->first();
            if ($referrer && ! Referral::where('referee_id', $user->id)->exists()) {
                Referral::create(['referrer_id' => $referrer->user_id, 'referee_id' => $user->id, 'code' => $refCode, 'status' => 'pending']);
                $profile->update(['referred_by' => $referrer->user_id]);
            }
            session()->forget('ref_code');
        }

        Auth::login($user);
        session()->regenerate();
        $warnings = $carts->mergeGuestCart($user->id);
        if (! empty($warnings)) {
            session()->flash('cart_warnings', $warnings);
        }
        $otp->logEvent($user, $mobile, true, 'customer_login', request()->ip());
        $this->dispatch('cart-updated');

        $this->redirectRoute('account.dashboard', navigate: false);
    }

    public function changeNumber(): void
    {
        $this->step = 'mobile';
        $this->code = '';
        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.store.login')->title('ورود به حساب کاربری | '.setting('store_name', 'الی گالری'));
    }
}
