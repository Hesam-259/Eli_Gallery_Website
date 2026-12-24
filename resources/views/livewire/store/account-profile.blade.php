<div class="container-eli py-10">
    <h1 class="section-title mb-6">پروفایل من</h1>
    @include('store.account._nav')
    <form wire:submit="save" class="panel max-w-2xl space-y-5">
        <div class="grid gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="pf-name" class="label">نام نمایشی</label>
                <input id="pf-name" type="text" class="input" wire:model="name" required>
                @error('name') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pf-first" class="label">نام</label>
                <input id="pf-first" type="text" class="input" wire:model="firstName">
                @error('firstName') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pf-last" class="label">نام خانوادگی</label>
                <input id="pf-last" type="text" class="input" wire:model="lastName">
                @error('lastName') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pf-email" class="label">ایمیل (اختیاری)</label>
                <input id="pf-email" type="email" dir="ltr" class="input ltr-num" wire:model="email">
                @error('email') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pf-nc" class="label">کد ملی (اختیاری)</label>
                <input id="pf-nc" type="text" inputmode="numeric" dir="ltr" class="input ltr-num" maxlength="10" wire:model="nationalCode">
                @error('nationalCode') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pf-birth" class="label">تاریخ تولد (میلادی، برای پاداش تولد)</label>
                <input id="pf-birth" type="date" dir="ltr" class="input ltr-num" wire:model="birthDate">
                @error('birthDate') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pf-gender" class="label">جنسیت</label>
                <select id="pf-gender" class="select" wire:model="gender">
                    <option value="">ترجیح می‌دهم نگویم</option>
                    <option value="female">زن</option>
                    <option value="male">مرد</option>
                    <option value="none">دیگر</option>
                </select>
                @error('gender') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="marketingOptIn"> با دریافت پیامک پیشنهادهای ویژه و تخفیف‌های الی گالری موافقم (اختیاری)</label>
        <p class="help-text">شماره موبایل <bdi class="ltr-num">{{ \App\Support\Persian::digits(auth()->user()->mobile) }}</bdi> شناسه ورود شماست و قابل تغییر نیست.</p>
        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">ذخیره تغییرات</button>
    </form>
</div>
