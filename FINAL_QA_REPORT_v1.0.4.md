# Eli Gallery v1.0.4 — Final QA & Security Report

تاریخ: 2026-12-25

## A. وضعیت GitHub (واقعی در زمان گزارش)

- Base SHA (`main` در شروع کار): `01237e8c2ab3af35302e544c7dcb60ede163e384` (v1.0.3)
- Branch محلی: `fix/v1.0.4-production-hardening-635d`
- PR: https://github.com/Hesam-259/Eli_Gallery_Website/pull/4 — ابزار Push این محیط مستقیماً روی `main` Push کرد (`c1e7cd7`، `ecd193b`، `a8115c7`، `b910e0c`)، بنابراین GitHub این PR را در Merge Commit `6c3fcb9` به‌صورت خودکار `closed` و `merged=True` نشان می‌دهد. آخرین Commit کد روی `main`: `b910e0c`.
- Tag / GitHub Release: ابزار این محیط امکان Push Tag یا ساخت Release را ندارد. Tag `v1.0.4` و Release ساخته نشدند و موفق اعلام نمی‌شوند.
- CI نهایی روی Commit کد `b910e0c`: هر چهار Check موفق‌اند — SQLite PHPUnit، MySQL 8 + Concurrency + Upgrade، Playwright Chromium، و Static/Audit/CDN Guard (Workflowهای `51786815527` و `51786815297`).
- دو خطای CI در همین دور پیدا و رفع شد: (۱) اسکیمای تولیدشدهٔ MySQL یک Unique Index تکراری داشت و `carts_active_key_unique` را نداشت؛ (۲) Honeypot خبرنامه با `left:-10000px` در RTL سرریز افقی ۱۰۰۰۰ پیکسلی ایجاد می‌کرد و تست Playwright را می‌شکست. هر دو اصلاح و با CI سبز تأیید شدند. MySQL و Playwright هنوز در محیط Local اجرا نشده‌اند (فقط در GitHub Actions).

## B. مشکلات پیدا‌شده و اصلاح‌شده در این دور

| مشکل | شدت | فایل‌ها | ریشه | اصلاح | تست Regression |
|---|---|---|---|---|---|
| خبرنامه Double Opt-in نداشت و ثبت فرم ایمیل لغوشده را فعال می‌کرد | بحرانی | `NewsletterForm`، `NewsletterController`، `NewsletterSubscriber`، Migration، Viewها | `updateOrCreate` با `is_active=true` | وضعیت `pending/active/unsubscribed/expired`، توکن تأیید یک‌بارمصرف ۲۵۶ بیتی Hash شده با انقضای ۲۴ ساعت، تأیید با POST، عدم فعال‌سازی ایمیل لغوشده بدون تأیید مالک، Rate Limit IP/ایمیل، Honeypot، Normalize ایمیل + Unique Index | `V104AdditionalTest` (double opt-in، replay، expiry، reactivation، rate limit/honeypot) |
| فعال‌سازی ایمیل Unsubscribe شده توسط شخص دیگر | بحرانی | `NewsletterForm` | ثبت دوباره وضعیت را active می‌کرد | ثبت دوباره فقط `pending` و نیازمند تأیید مالک ایمیل | `test_unsubscribed_email_cannot_be_reactivated...` |
| توکن‌های Plaintext قدیمی در دیتابیس باقی می‌ماندند و Backfill فقط در زمان ساخت ستون اجرا می‌شد | بالا | Migration `000600` | شرط `hasColumn` | Backfill و پاک‌سازی Plaintext برای همه ردیف‌ها حتی اگر ستون وجود داشته باشد | تست Migration/Upgrade |
| FarazSMS برای OTP از Endpoint ساده استفاده می‌کرد | بالا | `FarazSmsSender`، `OtpSmsSender`، `OtpService`، config | نبود ارسال الگویی OTP | OTP با `/ws/v1/sms/pattern` و `FARAZSMS_OTP_PATTERN_CODE/VAR`؛ کمپین با `/ws/v1/sms/simple` | `test_farazsms_otp_uses_pattern_endpoint...` |
| Kavenegar OTP از API معمولی استفاده می‌کرد و `otp_template` مصرف نمی‌شد | بالا | `KavenegarSmsSender` | نبود Verify Lookup | OTP با `POST /v1/{key}/verify/lookup.json` و `template` از `KAVENEGAR_OTP_TEMPLATE` | `test_kavenegar_otp_uses_verify_lookup...` |
| افشای احتمالی API Key در پیام خطای Transport | بالا | `KavenegarSmsSender`، `FarazSmsSender` | قرار دادن `$e->getMessage()` یا پیام Provider در خروجی | پیام‌های Sanitized و Redacted (`***`)؛ بدون URL/Exception خام | `test_kavenegar_otp_uses_verify_lookup_and_never_leaks_api_key` |
| Crash پیش از فراخوانی Provider، Cooldown را مسدود می‌کرد و کاربر قفل می‌شد | بالا | `OtpService`، `OtpCode`، Migration | ثبت رکورد پیش از ارسال بدون وضعیت Dispatch | `send_status` و `dispatched_at`؛ Cooldown فقط برای ردیف‌های Dispatched | `test_otp_crash_before_dispatch_does_not_lock_the_customer_out` |
| مسیر Fail-Open قفل سبد خرید | بحرانی | `CartService::cart()` | اجرای `resolve()` پس از `LockTimeoutException` | حذف Fallback؛ خطای کنترل‌شده + Unique `carts.active_key` | `test_active_cart_unique_key...` |
| امکان ساخت سبد فعال تکراری | بالا | Migration، `CartService`، `OrderService` | نداشتن قید دیتابیسی | ستون `carts.active_key` + Unique Index و Backfill بدون تغییر داده‌های قدیمی | تست بالا + Concurrency MySQL |
| Apply/Remove کوپن و کارت هدیه بدون تراکنش/قفل | بالا | `CartService` | قفل بیرون Transaction | همه عملیات داخل Transaction و قفل ردیف سبد/کارت هدیه | تست‌های Checkout/RBAC موجود + Suite |
| محصول بدون Variant قابل خرید بود بدون موجودی قابل کنترل | بحرانی | `CartService`، `OrderService` | ناسازگاری Variantless | معماری A: رد محصول بدون Variant در Cart/Merge/Checkout | `test_cart_rejects_products_without_any_variant...` |
| سفارش‌های آزمایشی موجودی واقعی را رزرو می‌کردند | بالا | `OrderService` | رزرو بدون تفکیک Test | Test Orders اصلاً Reserve نمی‌کنند | `SandboxIsolationTest` به‌روزرسانی‌شده |
| Migration ادغام ردیف‌های تکراری با `min(10, sum)` بی‌صدا تعداد را کاهش می‌داد | بالا | Migration `000600` | Clamp خاموش | توقف با `RuntimeException` و گزارش جزئیات اگر مجموع > ۱۰ باشد | تست Migration/Upgrade |
| فایل Migration منتشرشدهٔ v1.0.3 تغییر کرده بود | بالا | `2026_12_27_000500_remove_loyalty.php` | افزودن Preflight داخل Migration قدیمی | بازگردانی دقیق به نسخهٔ `main`؛ Preflight از طریق `eli:loyalty-removal-preflight` | `test_loyalty_preflight...published_migration_is_immutable` |
| ساخت گیرندگان کمپین یکجا در حافظه و یک Transaction طولانی بود | بالا | `Marketing`، سرویس‌های جدید `CampaignAudience`/`CampaignQueueService`، `ProcessCampaignRecipients` | `get()` و حلقه در یک Transaction | Chunked (۵۰۰)، تراکنش‌های کوچک، چرخهٔ `preparing → queued` | `test_campaign_queue_builds_recipients...` |
| گم‌شدن Job بین Commit و Dispatch و نبود Recovery برای ساخت نیمه‌کاره | بالا | `CampaignQueueService`، `EliCampaignRecoverCommand` | Dispatch پس از Commit | Recovery کمپین `queued` بدون Job (دقیقاً یک Job) و Resume کمپین `preparing` به‌صورت Idempotent | تست‌های Recovery |
| SMS Recipient بدون `user_id` بدون مدرک رضایت ارسال می‌شد | بالا | `ProcessCampaignRecipients` | نبود بررسی برای null user | Fail-Closed و ثبت `suppressed` | `test_sms_recipient_without_user_consent_record_is_suppressed_fail_closed` |
| ایمیل به عضویت Pending ارسال می‌شد | بالا | `ProcessCampaignRecipients`، `Marketing` | بررسی فقط `is_active` | `isConfirmed()` و وضعیت `active` | `test_pending_newsletter_subscriptions_are_suppressed_in_campaigns` |
| محدودیت تصویر فقط ضلع ۸۰۰۰ بود و Pixel Count کنترل نمی‌شد | متوسط | `MediaService` | نبود سقف Pixel | حداکثر ضلع ۶۰۰۰ و ۲۵ میلیون پیکسل پیش از Decode | `test_image_pixel_limit_is_enforced_before_decode` |
| نتیجهٔ `Storage::put` برای PDF بررسی نمی‌شد | بالا | `MediaService` | نادیده‌گرفتن نتیجه | استثنا و عدم بازگشت Path جعلی در صورت شکست | `test_pdf_attachment_storage_failure...` |
| ادعای نادرست گزارش قبلی دربارهٔ CSP (`unsafe-eval` وجود ندارد) | متوسط | `FINAL_QA_REPORT_v1.0.4.md`، `SecurityHeaders` | گزارش با کد هم‌خوان نبود | گزارش با مقدار واقعی هدر اصلاح شد؛ `script-src` شامل `'unsafe-eval'` (نیاز Alpine استاندارد Livewire) و `style-src` شامل `'unsafe-inline'` است | `SecurityHardeningTest` هدرها را بررسی می‌کند |
| اسکیمای MySQL تولیدشده Unique Index خبرنامه را تکراری می‌ساخت و `carts_active_key_unique` را نداشت | بالا | `scripts/gen_mysql_schema.php`، `database/install/eli_schema.sql`، Migration `000600` | Pretend Mode ایندکس‌های موجود را نمی‌دید و ساخت ایندکس سبد داخل `Schema::hasTable` بود | حذف Guard و حذف تکراری‌ها در Generator؛ بازتولید SQL | CI Job «Import generated SQL schema into an empty database» سبز شد |
| Honeypot خبرنامه در صفحات RTL سرریز افقی ۱۰۰۰۰ پیکسلی ایجاد می‌کرد | متوسط | `resources/views/livewire/store/newsletter-form.blade.php` | `left:-10000px` در جهت RTL `scrollWidth` را افزایش می‌داد | مخفی‌سازی در محل با عنصر ۱ پیکسلی Clip شده و شفاف | تست‌های PHPUnit خبرنامه + CI Playwright (بررسی Overflow) سبز شد |

## C. مشکلات باقی‌مانده / ریسک‌های پذیرفته‌شده

- **CSP:** `'unsafe-eval'` در `script-src` و `'unsafe-inline'` در `style-src` باقی مانده است. دلیل: Alpine استاندارد داخل Livewire 4 بدون Build سازگار CSP کار نمی‌کند و تغییر کورکورانه آن UI را می‌شکند. اقدام آینده: بررسی جایگزینی با Alpine CSP Build و تست کامل Playwright.
- **Exactly-once ارسال:** Providerها Idempotency Key ندارند؛ وضعیت `uncertain` ثبت می‌شود و ارسال خودکار مجدد انجام نمی‌شود، اما تحویل دقیقاً یک‌بار قابل تضمین نیست.
- **MariaDB:** فقط MySQL 8 در CI تست می‌شود؛ MariaDB واقعی تست نشده است (سازگاری DDL بر اساس استاندارد MySQL/MariaDB 10.4+ نوشته شده).
- **هاست اشتراکی واقعی، Cron/flock واقعی، SMTP واقعی، پیامک واقعی، درگاه واقعی، Firefox و Safari:** در این محیط تست نشده‌اند.
- **MySQL و Playwright محلی:** در این محیط سرویس MySQL نصب نبود و Chromium محلی به‌دلیل نبود کتابخانه‌های سیستمی اجرا نشد؛ این تست‌ها در GitHub Actions اجرا و سبز شدند.
- **Tag `v1.0.4` و GitHub Release:** نیازمند دسترسی نوشتن GitHub خارج از ابزارهای این محیط است؛ ساخته نشدند و نباید موفق اعلام شوند. PR #4 نیز به‌دلیل Push مستقیم روی `main` توسط GitHub با Merge Commit `6c3fcb9` بسته/ادغام شده است.

## D. نتایج تست‌ها (اجرای واقعی محلی)

- PHPUnit (SQLite in-memory): **176 passed، 6 skipped، 1247 assertions** (زمان اجرا حدود ۳۰ ثانیه)
  - ۶ تست Skipشده: کلاس `ConcurrencyMysqlTest` (نیازمند MySQL واقعی؛ طبق طراحی در CI با MySQL 8 اجرا می‌شود).
- Pint: **PASS** (۱۹۸ فایل)
- Composer validate: **valid**
- CDN Asset Guard: **PASS** (۶۵ فایل، ۰ منبع خارجی)
- Composer audit: **0 آسیب‌پذیری**؛ NPM audit (`--omit=dev`): **0 آسیب‌پذیری**
- Build (`npm run build`): در این دور تغییری در Assetها نبود؛ خروجی `public/build` موجود در ZIP استفاده شده است.
- MySQL 8 PHPUnit/Concurrency/Upgrade و SQL Import: محلی اجرا نشد (MySQL نصب نبود)؛ در CI روی Commit `b910e0c` **موفق** شد.
- Playwright Chromium (۸ تست، ۵ Viewport، ۳ تم، مشتری/مدیر، Asset محلی): محلی اجرا نشد؛ در CI روی Commit `b910e0c` **موفق** شد.
- MariaDB: اجرا نشد.
- Backup/Restore واقعی: اجرا نشد.

## E. دیتابیس

- Fresh Install روی SQLite از ZIP استخراج‌شده: موفق؛ نسخه `1.0.4`، جداول کاربردی + `migrations` (۶۰ جدول + جدول سیستمی SQLite)، ستون‌های `cart_items.variant_key`، `carts.active_key`، `newsletter_subscribers.status/confirmation_token_hash/...`، `otp_codes.send_status/dispatched_at`، `campaigns.suppressed_count` و مجوز `reports.export` موجود.
- Migration جدید: `2026_12_28_000600_v104_production_hardening.php` (افزایشی).
- Index/Unique جدید: `cart_items(cart_id, product_id, variant_key)`، `carts.active_key`، `newsletter_subscribers(status)`، `newsletter_subscribers(confirmation_token_hash)`، `newsletter_subscribers(email)`، `otp_codes(dispatched_at)`، `newsletter_subscribers(token_hash)`.
- Migrationهای قدیمی: `2026_12_27_000500_remove_loyalty.php` دیگر تغییر نکرده و با `main` یکسان است.
- Upgrade از v1.0.3: روی SQLite با تست‌های `LoyaltyRemovalMigrationTest` (Rollback/Re-Migrate/حفظ داده‌ها) موفق؛ Upgrade واقعی روی MySQL 8 در CI انجام می‌شود و محلی تست نشد.
- SQL Installer: `database/install/eli_schema.sql` بازتولید شد، ستون‌های جدید را دارد و `newsletter_subscribers_email_unique` فقط یک‌بار و `carts_active_key_unique` را شامل می‌شود (۵۹ جدول کاربردی + `migrations`). Import آن در MySQL 8 روی CI موفق شد.

## F. امنیت (خلاصه)

- Authentication/OTP: Rate Limit موبایل/IP، Cooldown، Max Attempts، Verify داخل تراکنش و قفل، وضعیت `uncertain` و Crash-safe Dispatch — تست‌شده روی SQLite؛ رفتار قفل واقعی روی MySQL در CI.
- Authorization/RBAC: Persistent Middleware، Authorization همهٔ Componentها، تفکیک View/Manage، Revocation فوری، Export با مجوز اختصاصی و Audit — تست‌شده.
- Input/Output: XSS Sanitizer، CSV Injection، Path Traversal پیوست خصوصی، MIME/امضای PDF، محدودیت Pixel تصویر — تست‌شده.
- Business Logic: Double Spend/Refund/Return/Coupon/Gift Card/Reservation در تست‌های موجود و جدید پوشش داده شد؛ سفارش‌های Fake دیگر موجودی واقعی را رزرو نمی‌کنند.
- Infrastructure: CSP Nonce (با `unsafe-eval` واقعی)، HSTS در Production/HTTPS، Referrer-Policy، X-Content-Type-Options، X-Frame-Options، Permissions-Policy، CSRF (فقط `newsletter/unsubscribe/*` برای RFC 8058 مستثنا)، Trusted Proxies از `.env`.
- Upload: MIME واقعی، SVG پذیرفته نمی‌شود، Re-encode تصویر، Random نام، PDF امضاشده و بررسی موفقیت ذخیره.

## G. انتشار

- ZIP: `dist/eli-gallery-v1.0.4.zip` — اندازه: حدود **۲۰.۵ مگابایت**، **9,714 فایل** (اندازهٔ دقیق و SHA-256 در فایل Checksum و پاسخ نهایی)
- SHA-256: مقدار دقیق در `dist/eli-gallery-v1.0.4.zip.sha256` ثبت شده و در پاسخ نهایی نیز اعلام می‌شود (برای جلوگیری از مرجع دوری، همین مقدار داخل خود بسته تکرار نشده است).
- اعتبارسنجی: `sha256sum -c dist/eli-gallery-v1.0.4.zip.sha256` → **OK**
- نصب تازه از ZIP استخراج‌شده: موفق (SQLite، `migrate:fresh --seed`، نسخه 1.0.4).
- فایل‌های ممنوع: در ZIP وجود ندارند (`.env` واقعی، `.git`، `node_modules`، `tests`، `dist`، SQLite، Log/Cache/Session/Lock).
- GitHub Tag/Release: **ساخته نشده** (محدودیت دسترسی ابزار).

## H. محدودیت‌ها (تست‌نشده)

- MySQL 8 واقعی و Concurrency Tests در این محیط Local (در CI موفق)
- Playwright/Chromium در این محیط Local (در CI موفق)
- MariaDB
- هاست اشتراکی واقعی، Cron/flock واقعی، Backup/Restore واقعی
- SMTP واقعی و تحویل واقعی ایمیل
- پیامک واقعی FarazSMS/Kavenegar با کلید واقعی
- درگاه پرداخت واقعی (در این نسخه وجود ندارد)
- Firefox و Safari
- Merge/Release/Tag روی GitHub (نیازمند دسترسی مالک)
