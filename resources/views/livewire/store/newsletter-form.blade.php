<form wire:submit="subscribe" class="space-y-2">
    <label for="newsletter-email" class="sr-only">ایمیل</label>
    <div class="flex gap-2">
        <input id="newsletter-email" type="email" class="input ltr-num" dir="ltr" placeholder="name@example.com" wire:model="email" required>
        <button type="submit" class="btn btn-primary shrink-0">عضویت</button>
    </div>
    {{-- Honeypot field: hidden from real users, filled only by bots. --}}
    <div aria-hidden="true" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);opacity:0;pointer-events:none;">
        <label for="newsletter-website">وب‌سایت</label>
        <input id="newsletter-website" type="text" tabindex="-1" autocomplete="off" wire:model="website">
    </div>
    <p class="muted text-xs leading-6">پس از ثبت ایمیل، لینک تایید عضویت برای شما ارسال می‌شود.</p>
    @error('email') <p class="error-text">{{ $message }}</p> @enderror
</form>
