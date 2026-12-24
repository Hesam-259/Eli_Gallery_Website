# گزارش انتشار در GitHub

## اطلاعات مخزن

| مورد | مقدار |
|---|---|
| نام مخزن | `Eli_Gallery_Website` |
| مالک | `Hesam-259` |
| آدرس مخزن | https://github.com/Hesam-259/Eli_Gallery_Website |
| دسترسی (Visibility) | عمومی (`public`) — بدون تغییر |
| شاخه پیش‌فرض | `main` |
| شاخه انتشار | `main` |
| شاخه کاری محلی | `freebuff/fab7557524e843e0c745b062` (هم‌تراز با `main`) |
| Commit انتشار | `8832b413e340048a9da3c3d0da94cbb89a0c494a` |
| پیام Commit | `release: publish Eli Gallery v1.0.0` |
| وضعیت Push | تاییدشده روی مخزن دور |

## تایید انتشار

- commit انتشار با `git fetch` و `git ls-remote origin` روی `refs/heads/main` تایید شد.
- محتوای درخت commit دور بررسی شد: پوشه‌های `app/`، `bootstrap/`، `config/`، `database/`، `docs/`، `public/`، `resources/`، `routes/`، `scripts/`، `storage/`، `tests/` و فایل‌های ریشه (`composer.json`، `composer.lock`، `package.json`، `package-lock.json`، `.env.example`، `README.md`) روی GitHub موجودند.
- وجود `dist/eli-gallery-v1.0.0.zip`، `dist/eli-gallery-v1.0.0.zip.sha256`، `database/install/eli_schema.sql`، `public/build/manifest.json` و گزارش‌ها روی مخزن دور تایید شد.
- دانلود مستقیم فایل ZIP از GitHub با درخواست HTTP بررسی شد: پاسخ `200` با حجم `14,027,931` بایت (حدود ۱۴ مگابایت).
- فایل SQL از GitHub با پاسخ `200` و حجم `44,718` بایت در دسترس است.

## آدرس‌های دانلود

- بسته انتشار: https://github.com/Hesam-259/Eli_Gallery_Website/raw/refs/heads/main/dist/eli-gallery-v1.0.0.zip
- چک‌سام SHA-256: https://github.com/Hesam-259/Eli_Gallery_Website/blob/main/dist/eli-gallery-v1.0.0.zip.sha256
- اسکیمای SQL: https://github.com/Hesam-259/Eli_Gallery_Website/blob/main/database/install/eli_schema.sql
- صفحه انتشارها (Release): https://github.com/Hesam-259/Eli_Gallery_Website/releases

## بسته انتشار

| مورد | مقدار |
|---|---|
| مسیر ZIP | `dist/eli-gallery-v1.0.0.zip` |
| حجم | `14,027,931` بایت (حدود ۱۴ مگابایت) |
| مسیر چک‌سام | `dist/eli-gallery-v1.0.0.zip.sha256` |
| SHA-256 | `95dd1cdd85736229b1ddc59fedcca33549bcede8b4962b47ceaf1c1c3904022f` |
| مسیر SQL | `database/install/eli_schema.sql` |
| تعداد جدول‌های SQL | ۶۱ جدول (به‌همراه جدول‌های پایه Laravel؛ ۶۲ دستور `create table`) |

بررسی ZIP:

- تست سلامت آرشیو با `unzip -t` بدون خطا بود.
- بسته شامل `vendor/` تولیدی، `public/build` (CSS و JS کامپایل‌شده)، `database/install/eli_schema.sql`، مستندات فارسی و گزارش‌ها است.
- بسته شامل `.env`، فایل‌های لاگ، پایگاه داده SQLite، کش‌ها، کلیدها یا اطلاعات شخصی مشتریان نیست.
- بررسی چک‌سام با `sha256sum -c dist/eli-gallery-v1.0.0.zip.sha256` نتیجه `OK` داد.
- `composer.lock` و `package-lock.json` حفظ و در مخزن منتشر شده‌اند.

روش بررسی چک‌سام پس از دانلود:

```bash
sha256sum eli-gallery-v1.0.0.zip
# خروجی باید برابر مقدار داخل فایل eli-gallery-v1.0.0.zip.sha256 باشد
# یا در صورت داشتن هر دو فایل در یک پوشه:
sha256sum -c eli-gallery-v1.0.0.zip.sha256
```

## GitHub Release

- وضعیت: **ساخته نشد.**
- دلیل: ابزار یکپارچه GitHub در این محیط فقط امکان `fetch`، `pull`، `push` و ساخت Pull Request را دارد و امکان ساخت Release یا Tag ندارد. توکن شخصی GitHub نیز در دسترس نبود.
- هیچ Tag با نام `v1.0.0` ساخته یا جابه‌جا نشد.
- برای ساخت Release دستی: صفحه https://github.com/Hesam-259/Eli_Gallery_Website/releases/new را باز کنید، Tag را `v1.0.0` بگذارید، عنوان `Eli Gallery v1.0.0 — Initial Production Release` را وارد کنید و دو فایل `dist/eli-gallery-v1.0.0.zip` و `dist/eli-gallery-v1.0.0.zip.sha256` را پیوست کنید.
- بسته انتشار در هر حال روی شاخه `main` زیر `dist/` موجود و قابل دانلود است.

## بررسی‌های پیش از انتشار

- **تست خودکار:** `php artisan test` در این مرحله اجرا شد؛ نتیجه: **۴۴ تست موفق، ۱۹۲ assertion، ۰ خطا** (PHP 8.4.23، SQLite حافظه‌ای).
- **لینک‌های مستندات:** همه لینک‌های نسبی `README.md`، `docs/*.md` و گزارش‌ها بررسی شدند؛ لینک شکسته‌ای وجود نداشت.
- **اسکن محرمانه‌بودن:** فایل‌های stage شده برای الگوهای کلید API، کلید خصوصی، توکن GitHub، `APP_KEY`، رمز پایگاه داده و کلیدهای Kavenegar/FarazSMS بررسی شدند؛ موردی یافت نشد.
- **تاریخچه قبلی:** تاریخچه موجود مخزن بررسی شد؛ فقط commit اولیه با یک خط `README.md` وجود داشت و محرمانه‌ای در آن نبود. بنابراین نیازی به چرخش (Rotation) هیچ کلیدی نیست.
- **بازبینی staging:** فهرست کامل ۲۷۹ فایل قبل از commit بررسی شد؛ هیچ `.env`، پایگاه داده محلی، لاگ، فایل آپلودی خصوصی یا کش در آن نبود.
- **محدودیت‌های تغییرنکرده:** MySQL واقعی، ارسال واقعی پیامک، درگاه پرداخت واقعی، تست مرورگر واقعی و استقرار روی هاست اشتراکی هنوز تایید نشده‌اند (جزئیات در `PROJECT_STATUS.md` و `TEST_REPORT.md`).

## فایل‌های کنارگذاشته‌شده به دلایل امنیتی/فنی

این فایل‌ها با `.gitignore` از commit کنار گذاشته شدند:

- `.env` (پیکربندی محلی و `APP_KEY`)
- `.env.*` به‌جز `.env.example`
- `database/database.sqlite` (پایگاه داده محلی)
- `storage/logs/laravel.log` و لاگ‌ها
- `storage/framework/` (کش، نشست و ویوهای کامپایل‌شده)
- `storage/app/private/` (محتوای آپلودی خصوصی کاربران؛ فقط `.gitignore` نگه داشته شد)
- `.phpunit.result.cache`
- `bootstrap/cache/*.php` (فایل‌های تولیدشده؛ فقط `.gitignore` نگه داشته شد)
- `node_modules/`
- `vendor/` در مخزن سورس (وابستگی‌های تولیدی داخل بسته ZIP موجود است؛ بازسازی با `composer install` از `composer.lock` ممکن است)
- کلیدها و پشتیبان‌ها (`*.pem`، `*.sqlite`، `*.sql.gz`، `*.key` و مانند آن)

## پوشه‌های مهم سورس روی مخزن

- `app/` — کنترلرها، مدل‌ها، سرویس‌ها، کامپوننت‌های Livewire و میدل‌ور
- `bootstrap/`، `config/`، `routes/` — راه‌اندازی، تنظیمات و مسیرها
- `database/migrations/`، `database/seeders/`، `database/factories/`
- `resources/` — قالب‌های Blade، CSS و JS
- `public/` — نقطه ورود، `.htaccess`، فونت‌ها، تصاویر، PWA و `public/build`
- `tests/` — تست‌های PHPUnit
- `docs/` — مستندات فارسی
- `dist/` — بسته انتشار و چک‌سام
- `scripts/` — اسکریپت تولید SQL

## مستندات

- [نصب](docs/INSTALLATION.md)
- [استقرار روی هاست اشتراکی](docs/DEPLOYMENT.md)
- [سازگاری با هاست](docs/HOSTING_COMPATIBILITY.md)
- [پیش‌نیازهای هاست](docs/HOSTING_REQUIREMENTS.md)
- [گزارش تست](TEST_REPORT.md)
- [گزارش امنیتی](SECURITY_REPORT.md)
- [رفع اشکال](docs/TROUBLESHOOTING.md)
- [وضعیت پروژه](PROJECT_STATUS.md)

## وضعیت نهایی Git و مشکلات باقی‌مانده

- وضعیت نهایی: درخت کاری محلی تمیز است و commit انتشار روی `origin/main` قرار دارد. این گزارش در یک commit مستنداتی بعدی اضافه شد.
- مشکل باقی‌مانده: ساخت GitHub Release و Tag به دلیل نبود قابلیت Release در ابزار یکپارچه و نبود توکن، انجام نشد و باید از طریق صفحه Releases گیت‌هاب به‌صورت دستی انجام شود.
- محدودیت‌های فنی نسخه ۱.۰.۰ (پرداخت آزمایشی، نبود پیامک واقعی بدون کلید، تست‌نشدن MySQL و هاست واقعی) همان‌طور که در گزارش‌ها آمده باقی است.
