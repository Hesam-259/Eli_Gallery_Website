<form wire:submit="subscribe" class="space-y-2">
    <label for="newsletter-email" class="sr-only">ایمیل</label>
    <div class="flex gap-2">
        <input id="newsletter-email" type="email" class="input ltr-num" dir="ltr" placeholder="name@example.com" wire:model="email" required>
        <button type="submit" class="btn btn-primary shrink-0">عضویت</button>
    </div>
    @error('email') <p class="error-text">{{ $message }}</p> @enderror
</form>
