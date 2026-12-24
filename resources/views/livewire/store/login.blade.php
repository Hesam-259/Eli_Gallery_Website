<div class="container-eli py-14 md:py-20">
    <div class="max-w-md mx-auto panel">
        <div class="text-center mb-8">
            <span class="w-14 h-14 rounded-full grid place-items-center mx-auto mb-4" style="background: var(--accent-soft)"><x-icon name="user" class="w-6 h-6 text-accent" /></span>
            <h1 class="section-title">ورود به {{ setting('store_name', 'الی گالری') }}</h1>
            <p class="muted text-sm mt-2 leading-8">ورود و ثبت‌نام فقط با شماره موبایل و رمز یک‌بارمصرف انجام می‌شود. نیازی به رمز عبور نیست.</p>
        </div>

        @if ($step === 'mobile')
            <form wire:submit="requestCode" class="space-y-4">
                <div>
                    <label for="login-mobile" class="label">شماره موبایل</label>
                    <input id="login-mobile" type="tel" inputmode="numeric" dir="ltr" autocomplete="tel" class="input ltr-num text-left" placeholder="09123456789" wire:model="mobile" required>
                    @error('mobile') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="requestCode">دریافت کد تایید</span>
                    <span wire:loading wire:target="requestCode">در حال ارسال...</span>
                </button>
                <p class="help-text text-center">با ورود، قواعد و حریم خصوصی الی گالری را می‌پذیرید.</p>
            </form>
        @else
            <form wire:submit="verify" class="space-y-4">
                <p class="text-sm muted text-center">کد ۶ رقمی ارسال‌شده به <bdi class="font-semibold ltr-num">{{ \App\Support\Persian::digits($mobile) }}</bdi> را وارد کنید.</p>
                <div>
                    <label for="login-code" class="label">کد تایید</label>
                    <input id="login-code" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code" class="input otp-input" wire:model="code" required>
                    @error('code') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                @if ($devHint)
                    <p class="badge badge-warning w-full justify-center py-1.5">{{ $devHint }}</p>
                @endif
                <button type="submit" class="btn btn-primary btn-block" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="verify">تایید و ورود</span>
                    <span wire:loading wire:target="verify">در حال بررسی...</span>
                </button>
                <button type="button" class="btn btn-ghost btn-block" wire:click="changeNumber">ویرایش شماره موبایل</button>
            </form>
        @endif
    </div>
</div>
