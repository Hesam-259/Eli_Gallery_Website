<div class="space-y-6">
    <section class="panel">
        <h2 class="font-semibold mb-4">وضعیت سیستم و اتصال سرویس‌ها</h2>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 text-sm">
            @php
                $items = [
                    ['محیط اجرا', $status['app_env'].($status['app_debug'] ? ' — حالت اشکال‌زدایی فعال است (برای تولید خطرناک)' : ''), ! $status['app_debug']],
                    ['HTTPS', $status['https'] ? 'فعال' : 'غیرفعال — برای تولید لازم است', $status['https']],
                    ['نسخه PHP', $status['php'], version_compare($status['php'], '8.3.0', '>=')],
                    ['درگاه پیامک', $status['sms_driver'].($status['sms_ready'] ? ' — آماده' : ' — تنظیم نشده (پیامک واقعی ارسال نمی‌شود)'), $status['sms_ready']],
                    ['ایمیل', $status['mail_driver'].(in_array($status['mail_driver'], ['log', 'array'], true) ? ' — تحویل واقعی انجام نمی‌شود' : ''), ! in_array($status['mail_driver'], ['log', 'array'], true)],
                    ['درگاه پرداخت', $status['payment_driver'].($status['payment_test_mode'] ? ' — حالت آزمایشی فعال' : ''), ! $status['payment_test_mode']],
                    ['نشست (Session)', $status['session_driver'], $status['session_driver'] === 'database'],
                    ['حافظه نهان (Cache)', $status['cache_store'], $status['cache_store'] === 'database'],
                    ['صف (Queue)', $status['queue'], $status['queue'] === 'database'],
                    ['نصب‌شده', $status['installed'] ? 'بله' : 'خیر — نصب‌کننده فعال است', $status['installed']],
                ];
            @endphp
            @foreach ($items as [$label, $value, $ok])
                <div class="p-3 rounded-xl" style="background: var(--surface-2)">
                    <span class="muted text-xs block">{{ $label }}</span>
                    <span class="block mt-1 text-sm">@if($ok)<span class="text-success">✓</span>@else<span class="text-warning">!</span>@endif {{ $value }}</span>
                </div>
            @endforeach
        </div>
        <p class="help-text mt-3">اطلاعات حساس مانند کلیدها هرگز اینجا نمایش داده نمی‌شوند. برای تغییر درگاه پیامک، ایمیل و پایگاه داده، فایل .env را ویرایش کنید.</p>
    </section>

    <form wire:submit="save" class="space-y-6">
        <div class="grid gap-6 xl:grid-cols-2">
            <section class="panel space-y-4">
                <h2 class="font-semibold">اطلاعات فروشگاه</h2>
                <div><label class="label" for="set-name">نام فروشگاه *</label><input id="set-name" type="text" class="input" wire:model="form.store_name">@error('form.store_name')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="set-phone">تلفن پشتیبانی</label><input id="set-phone" type="text" dir="ltr" class="input ltr-num" wire:model="form.support_phone"></div>
                    <div><label class="label" for="set-email">ایمیل پشتیبانی</label><input id="set-email" type="email" dir="ltr" class="input ltr-num" wire:model="form.support_email">@error('form.support_email')<p class="error-text">{{ $message }}</p>@enderror</div>
                </div>
                <div><label class="label" for="set-hours">ساعات پاسخگویی</label><input id="set-hours" type="text" class="input" wire:model="form.support_hours"></div>
                <div><label class="label" for="set-addr">نشانی فروشگاه</label><input id="set-addr" type="text" class="input" wire:model="form.store_address"></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="set-cur">واحد پول</label><input id="set-cur" type="text" class="input" wire:model="form.currency_label"></div>
                    <div><label class="label" for="set-digit">نوع اعداد</label><select id="set-digit" class="select" wire:model="form.digit_style"><option value="fa">اعداد فارسی (۱۲۳)</option><option value="en">اعداد لاتین (123)</option></select></div>
                </div>
                <div><label class="label" for="set-gv">کد تایید گوگل سرچ کنسول</label><input id="set-gv" type="text" dir="ltr" class="input ltr-num" wire:model="form.google_verification"></div>
            </section>

            <section class="panel space-y-4">
                <h2 class="font-semibold">باشگاه مشتریان و بازاریابی</h2>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="form.loyalty_enabled"> باشگاه مشتریان فعال باشد</label>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="l1">هر چند تومان خرید = ۱ امتیاز</label><input id="l1" type="number" class="input ltr-num" wire:model="form.loyalty_points_per_toman"></div>
                    <div><label class="label" for="l2">ارزش هر امتیاز (تومان)</label><input id="l2" type="number" class="input ltr-num" wire:model="form.loyalty_point_value_toman"></div>
                    <div><label class="label" for="l3">حداقل امتیاز قابل استفاده</label><input id="l3" type="number" class="input ltr-num" wire:model="form.loyalty_min_redeem_points"></div>
                    <div><label class="label" for="l4">انقضای امتیاز (روز — ۰ یعنی بدون انقضا)</label><input id="l4" type="number" class="input ltr-num" wire:model="form.loyalty_points_expiry_days"></div>
                    <div><label class="label" for="l5">پاداش معرف (امتیاز)</label><input id="l5" type="number" class="input ltr-num" wire:model="form.referral_reward_points"></div>
                    <div><label class="label" for="l6">هدیه عضو جدید (امتیاز)</label><input id="l6" type="number" class="input ltr-num" wire:model="form.referral_referee_points"></div>
                    <div><label class="label" for="l7">مهلت ویرایش نظر (روز)</label><input id="l7" type="number" class="input ltr-num" wire:model="form.review_edit_days"></div>
                    <div><label class="label" for="l8">آستانه هشدار موجودی</label><input id="l8" type="number" class="input ltr-num" wire:model="form.low_stock_threshold"></div>
                    <div><label class="label" for="l9">مهلت مرجوعی پس از تحویل (روز — ۰ یعنی غیرفعال)</label><input id="l9" type="number" class="input ltr-num" wire:model="form.return_window_days">@error('form.return_window_days')<p class="error-text">{{ $message }}</p>@enderror</div>
                </div>
                @foreach (['loyalty_points_per_toman', 'loyalty_point_value_toman', 'referral_reward_points'] as $field) @error('form.'.$field)<p class="error-text">{{ $message }}</p>@enderror @endforeach
            </section>
        </div>

        <section class="panel space-y-4">
            <h2 class="font-semibold">وضعیت فروشگاه</h2>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="form.store_closed"> بستن موقت فروشگاه (حالت تعمیرات) — مشتریان پیام «به‌زودی بازمی‌گردیم» می‌بینند؛ پنل مدیریت فعال می‌ماند.</label>
            <div><label class="label" for="set-mm">متن پیام تعمیرات</label><input id="set-mm" type="text" class="input" wire:model="form.maintenance_message"></div>
        </section>

        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">ذخیره تنظیمات</button>
    </form>
</div>
