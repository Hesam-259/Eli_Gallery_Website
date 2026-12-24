# گزارش نهایی QA و امنیت — Eli Gallery v1.0.1

**پایه:** `9bd759e9bd4068e247c5d5aa3bf4ba9ca6fd7e8d` (v1.0.0)
**شاخه:** `fix/pre-release-audit`

## نتیجه اجرای بررسی‌ها

| بررسی | دستور | نتیجه |
|---|---|---|
| تست خودکار کامل | `php artisan test` | **۷۸ تست موفق، ۴۸۰ assertion، ۰ خطا** (~۱۵ ثانیه، PHP 8.4.23، SQLite حافظه‌ای) |
| کشف مسیرها | `php artisan route:list` | ۶۸ مسیر ثبت شد |
| کامپایل قالب‌ها | `php artisan view:cache` | موفق |
| اعتبار composer | `composer validate --no-check-publish` | `composer.json` معتبر؛ هشدار قدیمی بودن `composer.lock` نسبت به `composer.json` (از پایه v1.0.0؛ بدون ارتقای وابستگی) |
| آسیب‌پذیری PHP | `composer audit` | **هیچ advisory امنیتی یافت نشد** |
| آسیب‌پذیری JS | `npm audit --package-lock-only` | **۰ آسیب‌پذیری** |
| Pint | `vendor/bin/pint --test` | سبک کد در چند فایل پایه (و برخی فایل‌های تغییر یافته) با تنظیمات Pint هم‌خوان نیست؛ این خطاهای سبکی نبوده و تست‌ها را تحت تاثیر قرار نمی‌دهد |
| بیلد asset | `public/build` موجود از v1.0.0 | در این تغییرات فایل CSS/JS تغییر نکرد؛ بیلد مجدد انجام نشد چون `node_modules` در محیط نصب نیست و تغییر فرانت‌اندی نداشتیم |
| مرورگر / Playwright | — | **اجرا نشد**؛ `node_modules`/مرورگر در این محیط آماده نبود. تست‌های HTTP و Livewire انجام شد ولی بررسی بصری ۳۶۰/۳۹۰/۷۶۸/۱۰۲۴/۱۴۴۰ و سه پوسته انجام نشد و باید قبل از انتشار نهایی توسط تیم انجام شود |
| MySQL 8 واقعی | workflow آماده شد | **در این محیط MySQL اجرا نشد (مسدود)**؛ `.github/workflows/mysql-tests.yml` اضافه شد تا در GitHub Actions اجرا شود |
| دیپلوی واقعی هاست اشتراکی | — | انجام نشد (نیازمند هاست واقعی) |

## پوشش تست‌های جدید/به‌روزرسانی‌شده

- `tests/Feature/RbacTest.php`: ۴۰۳ برای اکشن‌های مستقیم Livewire با نقش analyst در محصولات، انبار، سفارش‌ها، مشتریان، بازاریابی، پشتیبانی، تنظیمات، مدیران، محتوا و نظرات؛ عملکرد super-admin.
- `tests/Feature/OrderPrivacyTest.php`: مخفی ماندن یادداشت داخلی پس از باز کردن سفارش توسط مدیر؛ عدم نمایش در صفحه مشتری؛ IDOR سفارش/نتیجه پرداخت.
- `tests/Feature/SandboxIsolationTest.php`: عدم مصرف موجودی/فروش/کوپن/کارت هدیه/امتیاز واقعی در پرداخت آزمایشی؛ idempotency پرداخت/لغو/بازگشت وجه؛ بازگشت موجودی سفارش واقعی در مرجوعی؛ رد مرجوعی.
- `tests/Feature/ShippingAndCartTest.php`: محدودیت استان، حداقل سفارش، روش غیرفعال، هزینه flat/free/quantity، تنوع غیرفعال/نامعتبر/بیگانه، قیمت منفی، موجودی، ادغام سبد مهمان.
- `tests/Feature/AdminCrudSecurityTest.php`: ساخت/ویرایش محصول و تنوع، دسته/برند/کالکشن + چرخه، کوپن/کارت هدیه/سطح، بنر/صفحه/مقاله + XSS، فیلدهای تغییرناپذیر، allowlist تنظیمات/ظاهر.
- `tests/Feature/SecurityHardeningTest.php`: HtmlSanitizer، XSS ذخیره‌شده، CSV injection، پیوست خصوصی و IDOR، لغو خبرنامه، هدرهای CSP، انقضای نشست مدیر، فیلتر قیمت فارسی، JSON-LD ریال/IRR، favicon.
- `tests/Feature/MarketingCampaignTest.php`: رضایت پیامک/خبرنامه، صادق بودن وضعیت log، عدم ارسال تکراری، اعلان داخلی.
- `tests/Feature/CartCheckoutTest.php` به‌روزرسانی شد تا سیاست جدید sandbox را تایید کند (نه رفتار قدیمی).

## چیزهایی که هنوز باید قبل از تولید بررسی شود
1. اجرای workflow MySQL 8 در GitHub Actions و رفع خطای احتمالی MySQL (در این محیط MySQL نبود).
2. تست مرورگر واقعی (Playwright) برای RTL، سه پوسته، موبایل، منو، سبد، مراحل پرداخت و فرم‌های مدیر در عرض‌های ۳۶۰/۳۹۰/۷۶۸/۱۰۲۴/۱۴۴۰.
3. تنظیم واقعی `.env` (APP_KEY، DB، SMTP/SMS در صورت نیاز، HTTPS) و حذف `APP_DEBUG=true`.
4. تعیین Document Root روی `public` یا استفاده از `.htaccess` مطابق `docs/HOSTING_COMPATIBILITY.md`.
5. تست ارسال واقعی پیامک/ایمیل و درگاه پرداخت واقعی همچنان خارج از محدوده این نسخه است.
6. اجرای cron برای `eli:expire` و صف database worker (یا صف sync روی هاست) و محافظت از مسیر `/install` پس از نصب.
