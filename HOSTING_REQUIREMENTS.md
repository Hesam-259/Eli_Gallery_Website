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
