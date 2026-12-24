# تست‌ها

## اجرا

```bash
php artisan test
```

تست‌ها با PHPUnit 12 روی پایگاه داده SQLite حافظه‌ای (`phpunit.xml`: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`) اجرا می‌شوند و هر تست با `RefreshDatabase` پایگاه داده را از نو می‌سازد.

## فایل‌های تست

| فایل | پوشش |
|---|---|
| `tests/Unit/PersianTest.php` | نرمال‌سازی حروف عربی/فارسی، تبدیل ارقام، نرمال‌سازی موبایل، تبدیل و قالب‌بندی جلالی |
| `tests/Feature/ExampleTest.php` | باز شدن صفحه اصلی با پایگاه داده خالی |
| `tests/Feature/StorefrontTest.php` | صفحه اصلی، کاتالوگ، جستجوی فارسی، صفحه محصول، دسته، مجله، صفحات ثابت، رهگیری، sitemap، دسترسی مهمان به حساب، عدم دسترسی مشتری به پنل، باز شدن همه ۱۵ مسیر پنل مدیر توسط مدیر دمو |
| `tests/Feature/LoginFlowTest.php` | درخواست OTP و ورود مشتری جدید، رد کد اشتباه، رد موبایل نامعتبر، رد ورود مدیر از مسیر مشتری، رد حساب غیرفعال |
| `tests/Feature/CartCheckoutTest.php` | افزودن به سبد و محاسبه سمت سرور، رد تعداد بیش از موجودی، اعمال کوپن WELCOME10، پرداخت آزمایشی موفق، افزایش یک‌باره موجودی/فروش، idempotent بودن callback تکراری، جدا بودن امتیاز آزمایشی از موجودی واقعی، پرداخت ناموفق/منقضی و لغو با آزادسازی رزرو، بازگشت امتیاز و کوپن پس از لغو، صفحه پرداخت و دسترسی غیرمجاز و نتیجه سفارش |
| `tests/Feature/InstallerAndReviewTest.php` | نصب‌کننده بدون کلید (503)، نصب کامل با کلید درست/غلط (ساخت مدیر ارشد، اجرای CoreSeeder، قفل و 410 بعدی، عدم اجرای DemoSeeder)، ورود مدیر و رد رمز اشتباه، محدودیت نقش (دسترسی 403 به بخش‌های غیرمجاز)، تایید نظر و به‌روزرسانی امتیاز محصول، جداسازی گفتگوی مشتریان، قوانین تغییر وضعیت سفارش تا تحویل (نیازمند کد رهگیری برای ارسال) |
| `tests/Feature/AdminActionsTest.php` | ذخیره تنظیمات و ثبت audit، ذخیره ظاهر و رد رنگ نامعتبر، پاسخ پشتیبانی + اعلان مشتری + وضعیت pending، یادداشت داخلی (عدم اعلان و تغییر وضعیت)، ویرایش بخش صفحه اصلی، ساخت مدیر جدید و به‌روزرسانی مجوزهای نقش، فعال/غیرفعال و حذف محصول، ثبت audit |

## آنچه با تست خودکار پوشش داده نشده است

- تست مرورگر در Safari/Firefox و دستگاه واقعی (Playwright فقط Chromium headless اجرا شد؛ مسیرهای اصلی مشتری و مدیر پوشش داده شد).
- آپلود تصویر محصول از طریق UI مدیر و بعضی فرم‌های کمپین/محتوا در Playwright پوشش داده نشده‌اند.
- تست ارسال واقعی پیامک (Kavenegar/FarazSMS) — نیازمند کلید واقعی.
- تست اجرای migration روی MySQL واقعی در GitHub Actions (`Tests (MySQL 8 + SQLite)`) انجام و موفق شد.
- تست صف/کرون در محیط هاست.
- تست بار و امنیت (نفوذ).
- تست import فایل `database/install/eli_schema.sql` روی MySQL (در workflow MySQL خودکار انجام می‌شود).

## داده تست

در تست‌ها `DemoSeeder` با `$this->seed()` بارگذاری می‌شود. کد OTP آزمایشی در `LoginFlowTest` روی `123456` تنظیم می‌شود.

## نتیجه آخرین اجرا

PHPUnit: ۱۱۷ تست موفق، ۲ skip، ۷۸۸ assertion. Playwright: ۸ تست موفق. Pint: ۱۷۴ فایل PASS. جزئیات در [TEST_REPORT.md](../TEST_REPORT.md).

## به‌روزرسانی v1.0.1

- ۱۱۷ تست (۷۸۸ assertion، ۲ skip مخصوص MySQL) با `php artisan test` موفق شد. تست‌های جدید در `tests/Feature/` برای وفاداری/بازگشت وجه، گردش مرجوعی، هم‌زمانی کمپین، تفکیک گزارش‌ها، ایمنی نصب‌کننده، حسابرسی مجوزها و هم‌زمانی MySQL اضافه شدند.
- **Playwright E2E:** با `npm run build && npx playwright test` اجرا می‌شود (فایل‌های `tests/e2e/` و `playwright.config.ts`). ۸ تست موفق: ۵ viewport (۳۶۰/۳۹۰/۷۶۸/۱۰۲۴/۱۴۴۰)، RTL، سه پوسته، فروشگاه/محصول/سبد، ورود OTP آزمایشی، پروفایل، پشتیبانی با پیوست خصوصی، تسویه‌حساب و پرداخت آزمایشی، پنل مدیر و فرم‌ها؛ بررسی کنسول/شبکه/CSP. سرور تست با SQLite موقت `/tmp/eli_playwright.sqlite` و `OTP_TEST_CODE=123456` اجرا می‌شود. workflow `.github/workflows/browser-tests.yml` در CI آن را اجرا می‌کند.
- **MySQL واقعی:** workflow `.github/workflows/mysql-tests.yml` (migration/seeds/full reset/re-migrate/import SQL/بررسی schema/تست‌ها + job SQLite) در GitHub Actions با موفقیت اجرا شد (شامل `ConcurrencyMysqlTest`).


## v1.0.2

- `php scripts/scan_cdn_assets.php` / `npm run guard:cdn`: اسکن Blade/CSS/JS/manifest/sw و خروج ۱ در صورت وجود منبع اجرایی خارجی.
- `php artisan test` در SQLite و MySQL 8؛ تست‌های هم‌زمانی MySQL با پردازه‌های مستقل (`ConcurrencyMysqlTest`) شامل overlap کامل Job کمپین و رقابت انقضا/برگشت.
- Playwright: `tests/e2e/04-local-assets.spec.ts` با بلاک کامل درخواست‌های غیرهم‌مبدأ، ۵ viewport، سه پوسته، مسیرهای مشتری/مدیر، بررسی فونت/تصویر/کنسول/سرریز و تست PWA/آفلاین.
- Upgrade از v1.0.2 به v1.0.3 در CI MySQL با رکوردهای نمونه loyalty/referral، بررسی حذف کامل ساختار و حفظ داده‌های غیرمرتبط (نام کاربر، مبلغ و اقلام سفارش، تنظیمات دیگر).


## v1.0.3 — تست‌های جدید و CI

- `tests/Feature/LoyaltyRemovalMigrationTest.php`: پیش‌خوانی read-only، Upgrade از دیتابیس v1.0.2 با داده‌های Loyalty (reversal صفر، lot منقضی، بدهی، Referral)، حذف کامل جدول/ستون/Index/Setting، حفظ کاربر/سفارش/پرداخت/محصول/نظر/موجودی و مبالغ تاریخی، Rollback/Re-migrate و Retry پس از اجرای ناقص.
- `tests/Feature/OtpServiceTest.php`: Cooldown، مصرف یک‌باره، انقضا، سقف ۵ تلاش، کد قدیمی پس از ارسال مجدد، پیام کنترل‌شده در Production و نتیجه uncertain، رد شدن تست‌کد در production، عدم ثبت بدنه OTP در لاگ.
- `tests/Feature/SmsProviderTest.php`: طبقه‌بندی سه‌حالته Kavenegar/FarazSMS با `Http::fake` (accepted/rejected/uncertain، Timeout، JSON/HTTP نامعتبر، نبود API Key) و غیرفعال بودن log/array در production.
- `tests/Feature/CampaignQueueTest.php`: Dispatch واقعی به جدول `jobs`، اجرای واقعی `queue:work`، پردازش بیش از یک Batch، Worker Crash/Stale Lease، دستور `eli:campaign-recover`، قفل `flock` دستور `eli:queue-work`، عدم ارسال مجدد SMS با نتیجه uncertain، Job تکراری و تغییر نکردن وضعیت نهایی.
- `tests/Feature/ReturnsAuditTest.php`: Audit فقط‌خواندنی مرجوعی‌های approved/completed ناسازگار با وضعیت سفارش/پرداخت و عدم تغییر داده.
- `tests/Feature/ConcurrencyMysqlTest.php`: تست‌های چندپردازه‌ای MySQL برای OTP (عبور نکردن از max_attempts، مصرف یک‌باره کد صحیح، ساخت فقط یک کد با دو درخواست هم‌زمان بدون رکورد موجود)، تکمیل هم‌زمان مرجوعی توسط دو مدیر (Refund/رویداد یک‌بار) و Claim هم‌زمان گیرندگان کمپین.
- Playwright: مسیرهای اصلی مشتری/مدیر در پنج Viewport، سه Theme و با بلاک درخواست‌های غیرهم‌مبدأ؛ `docs/TESTING` قدیمی همچنان به‌عنوان تاریخچه حفظ شده است.
