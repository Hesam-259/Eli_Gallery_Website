# Eli Gallery v1.0.4 — Release Notes

تاریخ انتشار: 2026-12-25

این نسخه یک نسخه سخت‌سازی امنیتی، پایداری و اصلاح منطق فروشگاه است. هیچ قابلیت سالمی حذف نشده و سیستم Loyalty/Referral (که در v1.0.3 حذف شده بود) بازسازی نشده است. پرداخت و پیامک همچنان حالت آزمایشی/پیکربندی‌نشده دارند.

## تغییرات مهم

### امنیت پنل مدیریت و Livewire
- ثبت Middlewareهای `EnsureAdmin`، `EnsurePermission`، `EnforceSessionSecurity` و `EnsureStoreOpen` به‌عنوان Persistent Middleware در Livewire 4 تا درخواست‌های بعدی Component نیز مجوز را دوباره بررسی کنند.
- افزودن Authorization مستقل به تمام Componentهای مدیریتی (داشبورد، گزارش‌ها، رویدادها، پشتیبانی، مشتریان، سفارش‌ها، محصولات، انبار، نظرات، تنظیمات، ظاهر، محتوا، دسته‌بندی‌ها و کارکنان).
- تفکیک مجوزهای مشاهده و تغییر: `support.view` برای خواندن گفتگو، `support.manage` برای پاسخ/تغییر وضعیت؛ `marketing.view` برای مشاهده تب‌ها، `marketing.manage` برای تغییر.
- لغو مجوز در میانهٔ Session فوراً روی درخواست بعدی اثر می‌گذارد.
- `Customers` دیگر به حساب‌های مدیر دسترسی ندارد و تغییر ID در Livewire قابل سوءاستفاده نیست.

### گزارش‌ها و CSV
- مجوز اختصاصی `reports.export` اضافه شد (migration ارتقا + Seeder).
- نوع خروجی فقط از Allowlist (`orders`, `products`, `customers`) پذیرفته می‌شود و مقدار نامعتبر ۴۰۴ می‌گیرد.
- خروجی‌های سنگین با `chunkById` به‌صورت Streaming تولید می‌شوند؛ CSV Injection برای همه ستون‌های متنی خنثی می‌شود.

### بازاریابی، رضایت و صف
- رضایت بازاریابی/عضویت خبرنامه **در لحظهٔ ارسال** از دیتابیس بازخوانی می‌شود؛ گیرندهٔ لغوشده با وضعیت `suppressed` ثبت می‌شود و هرگز ارسال مجدد نمی‌شود.
- ستون `suppressed_count` به کمپین اضافه شد و در گزارش‌ها/نهایی‌سازی لحاظ می‌شود.
- `hasQueuedJob()` حالا Jobهای `reserved` را نیز می‌بیند و Job در حال اجرا قابل استثنا است تا Job تکراری ساخته نشود.
- خطاهای مبهم SMTP (پس از احتمال پذیرش پیام) به `uncertain` می‌روند و Retry خودکار ندارند؛ خطاهای قطعی قبل از ارسال (Connection/Auth) برای Retry امن باقی می‌مانند.
- Timeout اتصال/خواندن SMTP با `MAIL_TIMEOUT` (پیش‌فرض ۱۵ ثانیه) تنظیم شد.
- Headerهای `List-Unsubscribe` و `List-Unsubscribe-Post` اضافه شدند.

### خبرنامه و Unsubscribe
- درخواست GET فقط صفحهٔ تأیید را نشان می‌دهد و هیچ تغییری در عضویت نمی‌دهد (مقاوم در برابر Link Scanner).
- لغو عضویت با POST و Token تصادفی/غیرقابل‌حدس انجام می‌شود و Idempotent است.
- توکن‌های جدید فقط به‌صورت Hash (SHA-256) در `newsletter_subscribers.token_hash` ذخیره می‌شوند؛ توکن‌های قدیمی v1.0.3 برای سازگاری لینک‌های قبلی پشتیبانی می‌شوند.
- توکن هر گیرندهٔ کمپین جداگانه ساخته می‌شود و لغو عضویت فوراً در Worker اعمال می‌شود.

### سبد خرید و هم‌زمانی
- ستون `variant_key` غیرNULL به `cart_items` اضافه شد و Unique Index روی `(cart_id, product_id, variant_key)` ایجاد شد؛ ردیف‌های تکراری قدیمی ادغام می‌شوند.
- عملیات Add/Update/Remove/Clear با تراکنش و قفل ردیف سبد خرید انجام می‌شوند.
- ایجاد سبد فعال با قفل Cache سریال‌سازی شد.
- Checkout در صورت مشاهدهٔ اقلام تکراری آن را رد می‌کند و قیمت/موجودی/تخفیف همیشه از دیتابیس محاسبه می‌شود.

### OTP
- محدودیت IP مستقل از شماره موبایل و به‌صورت اتمیک (Cache Lock) اعمال می‌شود.
- در وضعیت `uncertain` پیامک، کد همچنان معتبر می‌ماند، کاربر به مرحلهٔ ورود کد هدایت می‌شود و کد جدید خودکار ساخته نمی‌شود.

### نظرات، مرجوعی و Migration
- تغییر وضعیت نظرات با تراکنش و قفل محصول انجام می‌شود و `rating_avg`/`rating_count` همیشه از نظرات تأییدشده بازمحاسبه می‌شود.
- دستور `eli:returns-audit` همهٔ وضعیت‌های مرجوعی (pending/approved/rejected/completed)، عدم تطابق مشتری/سفارش، پرداخت نامعتبر، Refund تکراری/ناقص و چند درخواست فعال را با شدت و پیشنهاد بررسی انسانی گزارش می‌کند؛ کاملاً فقط‌خواندنی است.
- Migration حذف Loyalty پیش از بازسازی جدول SQLite، وجود ستون/Index/Trigger سفارشی را بررسی می‌کند و در صورت وجود ساختار ناشناخته با خطای واضح متوقف می‌شود. Preflight دستور `eli:loyalty-removal-preflight` این موارد را گزارش می‌کند.

### SMS Provider
- `FarazSmsSender` با API رسمی FarazSMS/IranPayamak هم‌راستا شد: `POST https://api.iranpayamak.com/ws/v1/sms/simple` با هدر `Api-Key` و بدنهٔ `{text, recipients, line_number, number_format:"english"}` و تفسیر `{status: success|error}`. سه حالت `accepted/rejected/uncertain` حفظ شده است.

### دیتابیس و ارتقا
- Migration جدید: `2026_12_28_000600_v104_production_hardening.php` (فقط افزایشی).
- اسکیمای SQL نصب تازه به‌روزرسانی شد (`database/install/eli_schema.sql`).
- ارتقا از v1.0.3: فقط `php artisan migrate --force` و سپس پاک‌سازی Cache لازم است. پیش از ارتقا Backup بگیرید.

## محدودیت‌های شناخته‌شده
- تست MySQL و Playwright فقط در GitHub Actions اجرا می‌شوند (در محیط ساخت این نسخه، سرور MySQL و مرورگر Playwright نصب نبود).
- پیامک واقعی، SMTP واقعی، درگاه پرداخت واقعی، Cron/هاست اشتراکی واقعی، MariaDB، Firefox و Safari در این محیط تست نشده‌اند.
- ارسال «دقیقاً یک‌بار» (Exactly-once) تضمین نمی‌شود؛ Providerها Idempotency Key ندارند و موارد مبهم `uncertain` ثبت می‌شوند.
- Double Opt-in برای خبرنامه در معماری فعلی وجود ندارد؛ پیشنهاد می‌شود در نسخهٔ بعدی با بررسی اثر تجاری افزوده شود.
