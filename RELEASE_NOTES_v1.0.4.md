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

### خبرنامه: Double Opt-in، توکن امن و Unsubscribe
- **Double Opt-in کامل:** ثبت ایمیل فقط عضویت را در وضعیت `pending` ایجاد می‌کند؛ تا وقتی مالک ایمیل لینک تأیید را باز و فرم را POST نکند، عضویت فعال نمی‌شود.
- وضعیت‌ها: `pending`، `active`، `unsubscribed`، `expired`. ثبت دوبارهٔ ایمیل لغوشده نیز به‌صورت `pending` است و بدون تأیید مالک ایمیل فعال نمی‌شود.
- توکن تأیید ۲۵۶ بیتی تصادفی، یک‌بارمصرف، با انقضای ۲۴ ساعته و فقط به‌صورت SHA-256 ذخیره می‌شود. توکن لغو عضویت از توکن تأیید جداست و هر دو فقط در دیتابیس به‌صورت Hash نگهداری می‌شوند.
- ایمیل‌ها قبل از ذخیره lowercase می‌شوند و Unique Index روی ایمیل وجود دارد. در Migration، ایمیل‌های تکراری (case-insensitive) شناسایی می‌شوند و Migration بدون ادغام خاموش با خطای واضح متوقف می‌شود.
- محافظت ضداسپم: Rate Limit بر اساس IP و ایمیل، Honeypot و پیام یکسان برای جلوگیری از افشای وضعیت ایمیل.
- GET فقط فرم تأیید را نشان می‌دهد (بدون تغییر وضعیت)؛ POST تأیید/لغو را انجام می‌دهد. Unsubscribe با POST Idempotent است و RFC 8058 One-Click Unsubscribe (هدرهای `List-Unsubscribe` و `List-Unsubscribe-Post`) پشتیبانی می‌شود.
- هیچ ایمیل تبلیغاتی به عضویت `pending` یا `unsubscribed` ارسال نمی‌شود؛ وضعیت عضویت در لحظهٔ ارسال دوباره خوانده می‌شود.
- توکن‌های قدیمی v1.0.3 ابتدا Hash و سپس Plaintext آن‌ها پاک می‌شود؛ لینک‌های قدیمی از طریق `token_hash` معتبر می‌مانند.

### بازاریابی، رضایت و صف
- ساخت گیرندگان کمپین به‌صورت Chunked (۵۰۰ تایی) و در تراکنش‌های کوچک انجام می‌شود؛ حافظهٔ PHP با تعداد مشتریان رشد نمی‌کند.
- چرخهٔ وضعیت کمپین `preparing → queued → processing → sent/partial/failed/logged` است. اگر پردازش بین Commit وضعیت `queued` و Dispatch متوقف شود، دستور `eli:campaign-recover` کمپین بدون Job را پیدا کرده و دقیقاً یک Job جایگزین می‌سازد؛ اگر در میانهٔ ساخت گیرندگان متوقف شود، ساخت را به‌صورت Idempotent ادامه می‌دهد.
- رضایت بازاریابی/عضویت خبرنامه **در لحظهٔ ارسال** از دیتابیس بازخوانی می‌شود؛ گیرندهٔ لغوشده یا بدون رضایت قابل‌اثبات (مثلاً SMS بدون `user_id`) با وضعیت `suppressed` ثبت می‌شود و هرگز ارسال مجدد نمی‌شود.
- ستون `suppressed_count` به کمپین اضافه شد و در گزارش‌ها/نهایی‌سازی لحاظ می‌شود.
- `hasQueuedJob()` حالا Jobهای `reserved` را نیز می‌بیند و Job در حال اجرا قابل استثنا است تا Job تکراری ساخته نشود.
- خطاهای مبهم SMTP (پس از احتمال پذیرش پیام) به `uncertain` می‌روند و Retry خودکار ندارند؛ خطاهای قطعی قبل از ارسال (Connection/Auth) برای Retry امن باقی می‌مانند.
- Timeout اتصال/خواندن SMTP با `MAIL_TIMEOUT` (پیش‌فرض ۱۵ ثانیه) تنظیم شد.

### SMS و OTP
- **تفکیک OTP از کمپین:** OTP با قابلیت `OtpSmsSender` ارسال می‌شود؛ کمپین تبلیغاتی همچنان از مسیر Simple استفاده می‌کند.
- **FarazSMS:** OTP با Endpoint رسمی Pattern (`POST /ws/v1/sms/pattern` با `code` الگو، `recipient`، `attributes` و `line_number`) و کمپین با `/ws/v1/sms/simple` ارسال می‌شود. متغیرهای `.env`: `FARAZSMS_OTP_PATTERN_CODE` و `FARAZSMS_OTP_PATTERN_VAR` (پیش‌فرض `code`). اگر کد الگو تنظیم نشده باشد، نتیجه `rejected` است و هیچ Fallback به Simple وجود ندارد.
- **Kavenegar:** OTP با `POST /v1/{API-KEY}/verify/lookup.json` و پارامترهای `receptor`، `token`، `template` (از `KAVENEGAR_OTP_TEMPLATE`) ارسال می‌شود؛ کمپین از `sms/send.json`.
- هیچ Exception خام یا URL حاوی API Key در Log/خطا/پاسخ ذخیره نمی‌شود؛ پیام Provider نیز Sanitized و محدود می‌شود.
- وضعیت ارسال OTP (`send_status`، `dispatched_at`) ذخیره می‌شود: رکوردی که Process پیش از فراخوانی Provider متوقف شده، Cooldown را مسدود نمی‌کند و مشتری قفل نمی‌شود. در وضعیت `uncertain` کد معتبر می‌ماند و ارسال خودکار مجدد انجام نمی‌شود.
- محدودیت IP مستقل از شماره موبایل و به‌صورت اتمیک (Cache Lock) اعمال می‌شود.

### سبد خرید، موجودی و پرداخت آزمایشی
- ستون `variant_key` غیرNULL به `cart_items` اضافه شد و Unique Index روی `(cart_id, product_id, variant_key)` ایجاد شد. در Migration، ادغام ردیف‌های تکراری اگر مجموع تعداد بیش از سقف ۱۰ باشد بی‌صدا محدود نمی‌شود و Migration با ذکر جزئیات متوقف می‌شود.
- مسیر Fail-Open قفل سبد حذف شد: در صورت Timeout قفل، خطای کنترل‌شده برمی‌گردد و هرگز سبد بدون قفل ساخته نمی‌شود. ستون `carts.active_key` + Unique Index تضمین دیتابیسی برای جلوگیری از سبد فعال تکراری است.
- تمام مسیرهای Add/Update/Remove/Clear و Apply/Remove Coupon/Gift Card داخل Transaction و با قفل ردیف سبد خرید انجام می‌شوند؛ اعتبار و مالکیت کارت هدیه نیز زیر قفل بررسی می‌شود.
- محصول بدون Variant (بدون موجودی قابل کنترل) در Backend قابل خرید نیست و در Cart، Merge و Checkout رد می‌شود.
- Checkout محصول و Variant را با ترتیب ثابت (بر اساس ID) قفل می‌کند و قیمت/تخفیف/موجودی را از داده‌های قفل‌شده محاسبه می‌کند.
- سفارش‌های آزمایشی (Fake Gateway) دیگر موجودی واقعی را رزرو نمی‌کنند؛ ده‌ها سفارش آزمایشی نمی‌توانند موجودی واقعی را قفل کنند. هیچ درآمد واقعی ثبت نمی‌شود و `paid_test` از `paid` جدا است.

### نظرات، مرجوعی، آپلود و Migration
- تغییر وضعیت نظرات با تراکنش و قفل محصول انجام می‌شود و `rating_avg`/`rating_count` همیشه از نظرات تأییدشده بازمحاسبه می‌شود.
- دستور `eli:returns-audit` همهٔ وضعیت‌های مرجوعی (pending/approved/rejected/completed)، عدم تطابق مشتری/سفارش، پرداخت نامعتبر، Refund تکراری/ناقص و چند درخواست فعال را با شدت و پیشنهاد بررسی انسانی گزارش می‌کند؛ کاملاً فقط‌خواندنی است.
- آپلود تصویر: محدودیت Pixel Count (۲۵ میلیون پیکسل) و حداکثر ضلع ۶۰۰۰ پیکسل پیش از Decode، و ذخیرهٔ PDF فقط در صورت موفقیت واقعی `Storage::put` (بدون بازگشت Path جعلی).
- **Migrationهای منتشرشده دست‌نخورده‌اند:** فایل `2026_12_27_000500_remove_loyalty.php` دقیقاً به نسخهٔ `main` (v1.0.3) بازگردانده شد. Preflight ساختار سفارشی از طریق دستور فقط‌خواندنی `eli:loyalty-removal-preflight` انجام می‌شود.
- Migration جدید `2026_12_28_000600_v104_production_hardening.php` افزایشی است: `variant_key` + Unique Index، `carts.active_key` + Unique Index، ستون‌های Double Opt-in خبرنامه، `token_hash` و پاک‌سازی Plaintext، `send_status`/`dispatched_at` برای OTP، `suppressed_count`، مجوز `reports.export` و اتصال به نقش `store-admin`.
- اسکیمای SQL نصب تازه به‌روزرسانی شد (`database/install/eli_schema.sql`).

### CSP و هدرهای امنیتی
- CSP همچنان Nonce-based است. `script-src` شامل `'unsafe-eval'` است، چون Alpine استاندارد همراه Livewire 4 برای ارزیابی Expressionها به آن نیاز دارد؛ حذف آن بدون جایگزینی با Build سازگار CSP می‌تواند رابط کاربری را خراب کند. `style-src` نیز به‌دلیل استایل‌های درون‌خطی Alpine شامل `'unsafe-inline'` است. این وضعیت در گزارش QA به‌صورت واقعی ثبت شده است.

## محدودیت‌های شناخته‌شده
- تست MySQL و Playwright فقط در GitHub Actions اجرا می‌شوند (در محیط ساخت این نسخه، سرور MySQL و مرورگر Playwright نصب نبود).
- پیامک واقعی، SMTP واقعی، درگاه پرداخت واقعی، Cron/هاست اشتراکی واقعی، MariaDB، Firefox و Safari در این محیط تست نشده‌اند.
- ارسال «دقیقاً یک‌بار» (Exactly-once) تضمین نمی‌شود؛ Providerها Idempotency Key ندارند و موارد مبهم `uncertain` ثبت می‌شوند.
- CSP با `'unsafe-eval'` در `script-src` و `'unsafe-inline'` در `style-src` اجرا می‌شود (توضیح بالا).
