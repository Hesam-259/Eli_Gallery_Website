# پیش‌نیازهای هاست (خلاصه فنی)

## حداقل‌ها

| منبع | حداقل | پیشنهادی |
|---|---|---|
| PHP | 8.3 | 8.4 (تست‌شده) |
| حافظه PHP | 128MB | 256MB |
| MySQL / MariaDB | MySQL 8 / MariaDB 10.4 | MySQL 8.0+ |
| فضای دیسک | 150MB | 500MB (به‌همراه فایل‌های آپلودی) |
| پهنای باند | معمولی | بسته به ترافیک |
| Cron | ۱ کرون | هر ۱۰ دقیقه `eli:expire` |

## افزونه‌های PHP

الزامی: `pdo_mysql`, `mbstring`, `openssl`, `gd`, `fileinfo`, `zip`, `tokenizer`, `xml`, `ctype`, `curl`, `json`.

نصب‌کننده در صفحه اول وضعیت این افزونه‌ها را نشان می‌دهد: `pdo_mysql`, `mbstring`, `openssl`, `gd`, `fileinfo`, `zip` و قابل نوشتن بودن `.env`, `storage`, `bootstrap/cache`.

## محدودیت‌های عمدی

- بدون Redis، بدون Node، بدون WebSocket، بدون سرویس خارجی اجباری.
- بدون symlink؛ سرو رسانه از طریق مسیر کنترل‌شده `/media/{path}`.
- بدون وابستگی به `exec`/`proc_open` یا Cron داخل کد.

## سیاست‌های PHP پیشنهادی روی DirectAdmin

```ini
memory_limit = 256M
upload_max_filesize = 6M
post_max_size = 8M
max_execution_time = 60
```

سقف آپلود تصویر در کد ۴ مگابایت (`config/eli.php`) است تا زیر محدودیت‌های رایج هاست بماند.

## دسترسی‌های فایل

- `storage/` (کل پوشه به‌صورت بازگشتی)
- `bootstrap/cache/`
- `.env`

باید برای کاربر وب‌سرور قابل نوشتن باشند. برای امنیت، `storage/` و `vendor/` و `.env` نباید از وب قابل دسترسی باشند (با داکیومنت‌روت روی `public/` این تضمین می‌شود).

## به‌روزرسانی v1.0.1

- **PHP:** 8.3 یا بالاتر (تست‌شده با 8.4). افزونه‌های لازم: PDO MySQL، Mbstring، OpenSSL، GD، Fileinfo، Zip.
- **Node/Composer روی هاست لازم نیست:** بسته `vendor/` و `public/build` را دارد.
- **صف:** `QUEUE_CONNECTION=database` پیشنهاد می‌شود؛ جاب کمپین‌ها تکه‌ای (۵۰ گیرنده) است. اگر cron/worker ندارید می‌توانید روی هاست از `QUEUE_CONNECTION=sync` استفاده کنید (برای لیست‌های کوچک مناسب است).
- **cron:** اجرای `php artisan schedule:run` هر دقیقه یا حداقل `php artisan eli:expire` برای آزادسازی رزروهای منقضی.
- **نشست مدیر:** متغیر `ADMIN_SESSION_MINUTES` (پیش‌فرض ۱۲۰ دقیقه) و `CSP_REPORT_ONLY=false`.
- **CSP:** هدر غیرنسی؛ اگر وب‌سرور هدر را حذف/دوباره تنظیم می‌کند، نباید CSP داخلی را بازنویسی کند.
- **Document Root:** باید به `public/` اشاره کند. اگر امکان تغییر Document Root نیست، طبق `docs/HOSTING_COMPATIBILITY.md` فایل‌های `public/` را در `public_html` قرار دهید و مسیرهای `../eli` به ریشه برنامه اشاره کنند؛ **هرگز پوشه `app/`، `vendor/`، `.env` یا `storage/` را مستقیماً در `public_html` قرار ندهید.**
- **امنیت پس از نصب:** مسیر `/install` با فایل `storage/app/installed.lock` قفل می‌شود؛ توصیه می‌شود `InstallController`/مسیر نصب پس از نصب از دسترس خارج شود.
- **فایل‌های خصوصی:** `storage/app/private/support` و `storage/app/private/media` نباید از وب قابل دسترسی باشند.
- **MySQL:** اسکیمای دستی `database/install/eli_schema.sql` حالا `ENGINE=InnoDB` دارد. MySQL DDL تراکنشی نیست؛ در صورت خطای midway دیتابیس خالی بسازید یا بلوک `DROP TABLE` انتهای فایل را اجرا و دوباره import کنید.

