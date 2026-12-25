# Eli Gallery v1.0.4 — Final QA & Security Report

تاریخ: 2026-12-25

## ۱. وضعیت GitHub (واقعی)

- Base SHA (`main` در زمان شروع): `01237e8c2ab3af35302e544c7dcb60ede163e384`
- Commit جدیدی بعد از v1.0.3 روی `main` وجود نداشت.
- Branch کاری: `fix/v1.0.4-production-hardening-635d` (Branch همنام در Worktree چت دیگری رزرو بود؛ طبق قوانین Worktree به آن دست نزدیم.)
- PR: پس از Push ساخته می‌شود (لینک در پاسخ نهایی/توضیح PR).
- Tag/Release: تلاش می‌شود؛ اگر ابزار اجازه ندهد صریحاً گزارش می‌شود.

## ۲. مشکلات اصلاح‌شده (خلاصه)

| مشکل | شدت | علت ریشه‌ای | اصلاح | تست Regression |
|---|---|---|---|---|
| Middleware ادمین/Permission در درخواست‌های Livewire اجرا نمی‌شد | بحرانی | Livewire 4 به‌صورت پیش‌فرض Route Middleware را Persistent نمی‌کند | `Livewire::addPersistentMiddleware(...)` در AppServiceProvider | `test_admin_and_permission_middleware_are_persistent_for_livewire_updates` |
| نبود Authorization در خواندن/عملیات برخی Componentها (Customers::select، Orders::viewOrder، Reports::export، Logs و ...) | بحرانی | اتکا به Middleware اولیه Route + نبود بررسی در Component | افزودن `authorizeAdmin` به تمام متدها و `render`/`mount` و Authorization در Component | `V104HardeningTest`، `RbacTest`، `AuthorizationAuditTest` |
| تفکیک View/Manage نقض می‌شد (`marketing.setTab` و `support.select` نیازمند manage بودند) | بالا | مجوز manage برای عملیات خواندن | `marketing.view` برای tab، `support.view` برای خواندن گفتگو؛ mutationها همچنان manage | `test_view_permissions_allow_reading_but_never_mutation` |
| Customers می‌توانست حساب مدیر را هدف بگیرد | بالا | Query بدون محدودیت `is_admin=false` | محدودسازی select/toggle/revoke/render به مشتریان | `test_customer_module_requires_view_permission_and_cannot_target_admin_accounts` |
| Export گزارش‌ها مجوز اختصاصی نداشت و نوع نامعتبر به Export مشتریان می‌رفت | بالا | نبود Allowlist و مجوز | مجوز `reports.export`، Allowlist و ۴۰۴، Streaming با `chunkById` | `test_reports_export_requires_dedicated_permission_and_rejects_unknown_types` |
| Unsubscribe با GET قابل لغو بود (Link Scanner) و توکن قابل حدس/Plaintext ذخیره می‌شد | بالا | طراحی GET و ذخیره توکن خام | GET فقط تأیید، POST برای لغو Idempotent، ذخیره SHA-256 در `token_hash`، توکن جدا برای هر گیرنده | `test_newsletter_get_never_unsubscribes_and_post_is_idempotent`، `test_newsletter_tokens_are_stored_hashed...` |
| رضایت بازاریابی در لحظهٔ ارسال بررسی نمی‌شد | بحرانی | فقط زمان ساخت فهرست گیرنده چک می‌شد | بازخوانی دیتابیس در Worker و ثبت `suppressed` بدون ارسال | `test_sms_consent_revoked...`، `test_email_unsubscribe_after_campaign_creation...` |
| `hasQueuedJob()` Jobهای reserved را نمی‌دید | بالا | فیلتر `whereNull('reserved_at')` | بررسی همه Jobهای صف با امکان استثنای Job جاری | `test_reserved_queue_job_is_seen_but_current_job_can_be_excluded` |
| خطاهای مبهم SMTP برای Retry امن فرض می‌شدند و Timeout نداشت | بالا | همهٔ TransportExceptionها موقت فرض می‌شدند | Timeout با `MAIL_TIMEOUT`، تفکیک pre-accept، `uncertain` برای خطای مبهم | `test_smtp_timeout_is_configured_and_ambiguous_failures_are_classified` |
| ردیف تکراری سبد برای محصول بدون Variant | بحرانی | Unique با `variant_id=NULL` در SQLite/MySQL کار نمی‌کند | `variant_key` غیرNULL + Unique Index + ادغام ردیف‌های قدیمی + قفل ردیف سبد در تراکنش | `test_cart_variant_key_unique_index...`، `test_cart_add_aggregates...` |
| Rate Limit IP برای OTP با چند شماره هم‌زمان دور زده می‌شد | بالا | بررسی/افزایش غیراتمیک و داخل قفل شماره | Cache Lock مستقل برای IP + check/hit اتمیک | `test_otp_ip_rate_limit_is_atomic_across_different_mobiles` |
| UI پس از OTP نامشخص در مرحلهٔ موبایل می‌ماند | بالا | برگرداندن `ok=false` برای uncertain | برگرداندن `ok=true, uncertain=true` و هدایت به مرحلهٔ کد، حفظ اعتبار کد | `test_uncertain_otp_moves_user_to_code_entry_step` |
| Race Condition در Aggregate امتیاز محصول | متوسط | تغییر وضعیت و محاسبه بدون تراکنش/قفل | تراکنش + قفل محصول + بازمحاسبه در track | `InstallerAndReviewTest` (موجود) + بررسی کد |
| Race Condition در Refund/Return | بالا | بدون قفل ردیف | قفل ردیف Return/Order/Refund در `completeReturn`/`processRefund` (پیاده‌سازی v1.0.3) و تست هم‌زمانی MySQL | `ConcurrencyMysqlTest::test_two_admins_completing_same_return_refund_and_restock_exactly_once` |
| Audit مرجوعی ناقص | بالا | فقط approved/completed و بدون تطابق مشتری/Refund/تکرار | پوشش کامل وضعیت‌ها، شدت، پیشنهاد و خروجی کامل | `test_returns_audit_flags_pending_rejected_mismatch_and_duplicate_active_returns` |
| Migration حذف Loyalty ستون/Index/Trigger سفارشی را بی‌صدا حذف می‌کرد | بالا | بازسازی SQLite بدون Preflight | Preflight فقط‌خواندنی و توقف کنترل‌شده با Backup Requirement | `test_loyalty_migration_preflight_stops_on_unexpected_custom_column` |
| API FarazSMS نادرست بود | بالا | Endpoint/پارامترهای قدیمی | API رسمی `api.iranpayamak.com/ws/v1/sms/simple`، هدر `Api-Key`، بدنه/پاسخ رسمی | `test_farazsms_uses_official_api...` |
| دیتابیس ارتقا نیاز به ساختار جدید داشت | متوسط | نبود ستون/مجوز | Migration افزایشی v1.0.4 + به‌روزرسانی SQL Installer و Seeder | `V104HardeningTest` + `LoyaltyRemovalMigrationTest` |

## ۳. نتایج تست‌ها (محیط ساخت)

- PHPUnit (SQLite in-memory): **161 passed**، **1159 assertions**، **6 skipped**
  - ۶ تست Skipشده: ۶ تست کلاس `ConcurrencyMysqlTest` (نیازمند MySQL واقعی؛ در CI با سرویس MySQL 8 اجرا می‌شوند).
- Composer validate: معتبر
- Composer audit: 0 آسیب‌پذیری
- NPM audit: 0 آسیب‌پذیری
- Pint: PASS (194 فایل)
- Build: موفق (`npm run build` – Vite/Tailwind)
- CDN Asset Guard: PASS (63 فایل، 0 منبع خارجی)
- MySQL Tests: در این محیط MySQL نصب نبود؛ اجرا نشد (CI workflow موجود است).
- Playwright: در این محیط مرورگر نصب نبود؛ اجرا نشد (CI workflow موجود است).
- Browser Errors: اندازه‌گیری نشد.

## ۴. دیتابیس

- جدول‌های کاربردی: ۵۹ جدول (+ جدول `migrations` = ۶۰)
- Migration جدید: `2026_12_28_000600_v104_production_hardening` (افزایشی: `variant_key` + Unique Index، `token_hash` + Index، `suppressed_count`، مجوز `reports.export` و اتصال به نقش `store-admin`)
- Fresh Install: با `migrate:fresh --seed` هم در مخزن و هم از ZIP استخراج‌شده روی SQLite بررسی شد (موفق). نصب SQL Installer روی MySQL واقعی در این محیط تست نشد؛ SQL بازتولید و ساختار آن بررسی شد.
- Upgrade از v1.0.3: تست‌های `LoyaltyRemovalMigrationTest` (Rollback/Re-migrate/حفظ داده‌ها) موفق؛ ارتقای واقعی روی MySQL در این محیط ممکن نبود.
- حفظ داده‌ها: تمام داده‌های سفارش/پرداخت/محصول/کاربر/نظرات/موجودی/کوپن/کارت هدیه در Migration حفظ می‌شوند؛ فقط ردیف‌های تکراری سبد بدون Variant با هم ادغام می‌شوند.

## ۵. انتشار

- ZIP: `dist/eli-gallery-v1.0.4.zip` (اندازه: 20,481,341 بایت، 9,709 فایل)
- SHA-256: `5d88126546429ad0c4460cc9a06820245e26d4f62e57b020d97522467eec21a3` (`dist/eli-gallery-v1.0.4.zip.sha256`)
- اعتبارسنجی: `sha256sum -c` موفق؛ استخراج و نصب تازه از ZIP استخراج‌شده روی SQLite موفق (version=1.0.4، ۶۰ جدول، `variant_key` و مجوز `reports.export` موجود). فایل‌های `.env` واقعی، `.git`، `node_modules`، `tests`، SQLite، Log/View/Lock و بسته‌های قدیمی در ZIP نیستند.
- روش نصب: استخراج ZIP، تنظیم Document Root روی `public/`، کپی `.env.example` به `.env`، باز کردن `/install` با `INSTALL_KEY` (یا Import اسکیمای SQL). برای ارتقا: Backup، کپی فایل‌ها (بدون حذف `.env` و `storage/`)، `php artisan migrate --force`، پاک‌سازی Cache.

## ۶. محدودیت‌ها (تست‌نشده در این محیط)

- Hاست اشتراکی واقعی، Cron واقعی، flock روی هاست واقعی
- شبکه ایران و دسترسی به Providerهای ایرانی
- SMTP واقعی و تحویل واقعی ایمیل
- پیامک واقعی (FarazSMS/Kavenegar) و اعتبارسنجی با حساب واقعی
- درگاه پرداخت واقعی (پرداخت همچنان آزمایشی است)
- MySQL/MariaDB واقعی در این محیط (CI فقط MySQL 8 را اجرا می‌کند؛ MariaDB تست نشده)
- Playwright/Chromium روی Viewportها و تم‌ها در این محیط
- Firefox و Safari
- Double Opt-in خبرنامه پیاده‌سازی نشد (فقط به‌عنوان پیشنهاد امنیتی مستند شد)
- CSP: `unsafe-eval` در کد ارسال هدر وجود ندارد (تست‌های امنیتی هدرها را تأیید می‌کنند).
