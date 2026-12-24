# از اینجا ادامه دهید

## به‌روزرسانی v1.0.3

- شاخه کاری: `refactor/v1.0.3-remove-loyalty-and-hardening` روی پایه `599c682` (v1.0.2).
- تغییرات اصلی: حذف کامل Loyalty/Referral با Migration جدید و Preflight؛ صف واقعی کمپین با `eli:queue-work`/`eli:campaign-recover` و قفل `flock`؛ OTP اتمیک و کنترل خطای SMS؛ `SmsResult` سه‌حالته؛ دستور `eli:returns-audit`؛ Workflow ارتقا از v1.0.2 و Job کیفیت CI.
- مستندات کلیدی: [FINAL_QA_REPORT_v1.0.3.md](FINAL_QA_REPORT_v1.0.3.md)، [RELEASE_NOTES_v1.0.3.md](RELEASE_NOTES_v1.0.3.md)، [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)، [docs/HOSTING_COMPATIBILITY.md](docs/HOSTING_COMPATIBILITY.md)، [docs/INSTALLATION.md](docs/INSTALLATION.md)، [docs/DATABASE.md](docs/DATABASE.md).

## گام‌های بعدی پیشنهادی

1. نتیجه CI نهایی PR/Main را ببینید (MySQL 8، SQLite، Playwright، Quality).
2. روی هاست واقعی: `.env` تولیدی، `APP_DEBUG=false`، HTTPS، Document Root به `public`، Cron هر دقیقه `schedule:run`، `SMS_DRIVER` واقعی و Backup قبل از ارتقا.
3. پرداخت واقعی را در نسخه بعدی با آداپتور درگاه و Callback امن اضافه کنید؛ درگاه فعلی عمداً آزمایشی است.
4. تست روی هاست اشتراکی واقعی، شبکه ایران، MariaDB و Firefox/Safari را انجام دهید.

## نکات محیط

- PHP: `export PATH=$HOME/tools/php:$PATH`؛ Composer: `php $HOME/tools/composer.phar`.
- تست: `php artisan test --compact` (SQLite حافظه‌ای)؛ Playwright: `npm run build && npx playwright test`.
- بازسازی SQL: `php scripts/gen_mysql_schema.php` (بدون نیاز به MySQL).
- اسکن CDN: `php scripts/scan_cdn_assets.php`.

## تاریخچه

- v1.0.2: حذف CDN، PWA `eli-v2`، دفتر امتیاز/بدهی (در v1.0.3 حذف شد). گزارش تاریخی در `FINAL_QA_REPORT.md` حفظ شده است.
