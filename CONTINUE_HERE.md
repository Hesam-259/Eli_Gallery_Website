# از اینجا ادامه دهید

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
