## به‌روزرسانی v1.0.2 (شاخه fix/v1.0.2-ledger-offline-hardening)

- تحویل کدها انجام شد: دفتر lot/debt، انقضا، هم‌زمانی کمپین، مرجوعی، حذف CDN، PWA `eli-v2`، گارد `scripts/scan_cdn_assets.php`، تست‌های جدید و مستندات.
- مستندات کلیدی: [docs/LOYALTY_LEDGER.md](docs/LOYALTY_LEDGER.md)، [FINAL_QA_REPORT.md](FINAL_QA_REPORT.md)، [HOSTING_REQUIREMENTS.md](HOSTING_REQUIREMENTS.md) (بخش Self-hosted Assets and Iran Connectivity Resilience).
- گام‌های بعدی: نتیجه CI (MySQL/SQLite + Playwright) را ببینید؛ پس از سبز شدن PR را merge کنید؛ سپس بسته `dist/eli-gallery-v1.0.2.zip` + `.sha256` را از `main` بسازید (v1.0.0/v1.0.1 را بازنویسی نکنید) و در صورت امکان Release/Tag با نام `v1.0.2` بسازید.
- محدودیت‌ها: پرداخت/پیامک واقعی فعال نیست؛ دسترس‌پذیری واقعی از شبکه ایران تست نشده است؛ سایت کاملاً آفلاین نیست.

# از اینجا ادامه دهید

## به‌روزرسانی v1.0.1 (شاخه fix/pre-release-audit)

- کارهای بازبینی نهایی v1.0.1 انجام و PR #1 در commit `6377ad96362ae2903ddcc0bf2118c3c6b1519815` به `main` merge شد: PHPUnit **۱۱۷ موفق / ۲ skip / ۷۸۸ assertion**، Playwright **۸ موفق**، Pint PASS، build و composer/npm audit موفق، rollback/re-migrate و MySQL CI موفق. بسته نهایی `dist/eli-gallery-v1.0.1.zip` و `.sha256` از `main` بازسازی شد.
- گام‌های بعدی پیشنهادی:
  1. PR #1 بسته شد (`merged`).
  2. workflowهای GitHub Actions `Tests (MySQL 8 + SQLite)` و `Browser Tests (Playwright)` روی commit نهایی PR موفق بودند؛ پس از merge نیز نتیجه workflow اصلی `main` را ببینید.
  3. روی هاست واقعی: `.env` تولیدی، `APP_DEBUG=false`، HTTPS، Document Root به `public`، cron و صف database را تنظیم و نصب را تست کنید.
  4. پس از اطمینان، Release جدید v1.0.1 را در GitHub با فایل ZIP و SHA-256 بسازید (ابزار این محیط امکان ساخت Release/Tag را نداشت).
- نکته: درایور پرداخت و پیامک عمداً آزمایشی است؛ درگاه واقعی و OTP واقعی پیاده نشده‌اند.
- اجرای محلی Playwright: `npm run build && npx playwright test` (برای بار اول `npx playwright install --with-deps chromium`).


## وضعیت فعلی

- همه کد نوشته شده، ۴۴ تست موفق است، دارایی‌ها build شده و بسته انتشار در `dist/eli-gallery-v1.0.0.zip` است.
- مستندات فارسی در `README.md` و `docs/` است.

## گام‌های بعدی پیشنهادی (به ترتیب اولویت)

1. **تست واقعی روی مرورگر:** `php -S 127.0.0.1:8000 -t public public/index.php` (یا `php artisan serve` اگر در دسترس است) و بررسی سه پوسته، منوی موبایل، افزودن به سبد از صفحه محصول، تسویه‌حساب، ورود OTP با کد `123456` (محیط محلی)، پنل مدیر و همه بخش‌ها. سپس رفع خطاهای احتمالی UI/JS.
2. **قرار دادن `INSTALL_KEY` و آزمایش واقعی نصب‌کننده روی یک پایگاه MySQL واقعی.**
3. **import کردن `database/install/eli_schema.sql` روی MySQL 8 و رفع خطاهای احتمالی DDL.**
4. **افزودن درگاه پرداخت واقعی:** پیاده‌سازی `PaymentGateway` برای درگاه ایرانی (مثلاً زرین‌پال/آیدی‌پی)، مسیر callback امن، ثبت `payment_status=paid` و `is_test_transaction=false`، و حذف برچسب آزمایشی برای آن تراکنش‌ها. سپس تست کامل.
5. **پیکربندی SMS واقعی** (Kavenegar/FarazSMS) و تست OTP روی شماره واقعی؛ فعال‌سازی پیامک هشدار ورود مدیر.
6. **امنیت تکمیلی:** CSP سازگار با Livewire، ۲FA مدیر، اعمال `admin_session_minutes`، بازیابی رمز مدیر، Captcha/محدودیت تطبیقی OTP، `composer audit`.
7. **بهبودهای UX:** مقایسه محصولات، جستجوی اختصاصی، ارسال ایمیل تراکنشی.
8. **تست‌های بیشتر:** فرم محصول با آپلود تصویر، انبار، کمپین‌ها، سفارش‌ها در پنل.

## نکات محیط

- PHP: `export PATH=$HOME/tools/php:$PATH` (باینری CLI در `$HOME/tools/php/php`)، Composer: `php $HOME/tools/composer.phar`.
- پایگاه داده محلی: SQLite (`database/database.sqlite`)؛ تست‌ها: SQLite `:memory:`.
- بازسازی داده دمو: `php artisan migrate:fresh --seed --force`.
- build دارایی‌ها: `npm run build`.
- ساخت مجدد SQL: `php scripts/gen_mysql_schema.php`.
- ساخت مجدد بسته: مراحل در `docs/DEPLOYMENT.md` / بخش بسته‌بندی در گفتگو.

## حساب‌های آزمایشی (فقط محلی/دمو)

- مدیر: `admin@eli.test` / `Admin@12345`
- مشتری: `09120000000` (کد OTP آزمایشی محلی: `123456`)
- کوپن: `WELCOME10`، `AUTUMN5` (خودکار)
- کارت هدیه آزمایشی: `TESTGIFT`
