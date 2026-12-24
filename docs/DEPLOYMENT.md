# استقرار روی هاست اشتراکی (DirectAdmin / cPanel)

## ساختار پوشه پیشنهادی

```
/home/USER/eli-gallery/          ← محتوای بسته انتشار (خارج از public_html)
    app/  bootstrap/  config/  database/  docs/  public/  resources/  routes/  storage/  vendor/ ...
    .env  (ساخته‌شده توسط شما)
/home/USER/public_html/          ← داکیومنت‌روت دامنه
```

راه‌های تنظیم داکیومنت‌روت:

- **روش ترجیحی:** در DirectAdmin → Domain Setup → Document Root را روی `~/eli-gallery/public` بگذارید.
- **اگر ممکن نیست:** دامنه را به `public_html` اشاره دهید و محتوای `public/` را داخل `public_html` کپی کنید:
  1. `public_html/index.php` را ویرایش کنید: مسیرهای `require __DIR__.'/../vendor/autoload.php'` و `$app = require_once __DIR__.'/../bootstrap/app.php'` را به مسیر `~/eli-gallery/...` تغییر دهید (`__DIR__.'/../eli-gallery/...'`).
  2. محتوای `public/build`، `public/fonts`، `public/icons`، `public/images`، `public/sw.js`، `public/manifest.webmanifest`، `public/offline.html`، `public/install.css` را در `public_html` قرار دهید (یا با `.htaccess` به `~/eli-gallery/public` هدایت کنید).
  3. Astro: پوشه `storage` و `vendor` نباید از طریق وب قابل دسترسی باشند.

## فایل `.htaccess` نمونه (در صورت داکیومنت‌روت نامعتبر)

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ /eli-gallery/public/$1 [L]
</IfModule>
```

## HTTPS

- SSL (Let's Encrypt) را در پنل فعال کنید و `APP_URL` را با `https://` بنویسید.
- `SESSION_SECURE_COOKIE=true` را نگه دارید.
- در `AppServiceProvider` اگر `APP_URL` با `https://` شروع شود، همه لینک‌ها HTTPS می‌شوند.

## مجوز فایل‌ها

```bash
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;
chmod -R 775 storage bootstrap/cache
```

فایل `.env` را با `chmod 600` یا `640` محدود کنید. پوشه‌های `storage/`، `bootstrap/cache/` و `.env` باید قابل نوشتن توسط کاربر وب‌سرور باشند (در DirectAdmin معمولا مالکیت فایل‌ها با کاربر وب‌سرور یکی است).

## کش‌ها و بهینه‌سازی (بدون SSH)

نسخه ۱.۰.۰ بدون نیاز به اجرای دستی کش ساخته می‌شود. اگر SSH دارید:

```bash
php artisan eli:cache      # config:cache + route:cache + view:cache
php artisan eli:cache --help
```

`eli:cache` پوشش‌دهنده `config:cache`، `route:cache` و `view:cache` است. اگر روی هاست SSH نیست، می‌توانید یک فایل PHP موقت بسازید که `Artisan::call('eli:cache')` را اجرا کند و بلافاصله حذفش کنید، یا از حالت ارتقای نصب‌کننده (`/install?mode=upgrade`) استفاده کنید که همین دستور را اجرا می‌کند.

**نکته:** پس از اجرای `config:cache`، تغییر `.env` تا زمان اجرای مجدد کش اعمال نمی‌شود. اگر بعد از آن `.env` را تغییر دادید، دوباره `eli:cache` را اجرا کنید یا فایل‌های `bootstrap/cache/config.php` و `routes-v7.php` را حذف کنید.

## کرون‌جاب‌ها (مهم)

DirectAdmin → Cron Jobs → یک کرون با فرکانس هر ۱۰ دقیقه:

```
*/10 * * * * /usr/local/bin/php /home/USER/eli-gallery/artisan eli:expire >> /dev/null 2>&1
```

یا اگر `php-cli` با مسیر دیگری است، مسیر صحیح را از پشتیبانی میزبان بپرسید. این دستور:

- سفارش‌های پرداخت‌نشده قدیمی‌تر از ۳۱ دقیقه را لغو و رزرو موجودی، امتیاز، کارت هدیه و کوپن را آزاد می‌کند.
- امتیازهای وفاداری منقضی‌شده را ثبت می‌کند.

جایگزین: `* * * * * /usr/local/bin/php /home/USER/eli-gallery/artisan schedule:run >> /dev/null 2>&1`

## صف (Queue)

`QUEUE_CONNECTION=database` تنظیم شده است. در نسخه فعلی هیچ Job پس‌زمینه‌ای به صف سپرده نمی‌شود؛ اعلان‌ها همزمان (sync در همان درخواست) ثبت می‌شوند. اگر بعداً Job اضافه شد، باید یا کرون `queue:work --stop-when-empty` هر دقیقه اجرا شود یا `QUEUE_CONNECTION=sync` بماند. ارسال پیامک در کد فعلی همزمان انجام می‌شود و در صورت خطای سرویس‌دهنده، پیام خطا به کاربر نشان داده می‌شود.

## پشتیبان‌گیری خودکار

روش پیشنهادی: Backup در پنل DirectAdmin برای فایل‌ها و پایگاه داده + یک کرون هفتگی برای پشتیبان دیتابیس با `mysqldump`. جزئیات در [BACKUP.md](BACKUP.md).

## چک‌لیست پس از استقرار

- [ ] باز شدن صفحه اصلی با HTTPS و نمایش فونت‌ها و تصاویر
- [ ] باز شدن `/admin/login` و ورود با حساب مدیر ساخته‌شده در نصب
- [ ] حذف `INSTALL_KEY` از `.env` و تست اینکه `/install` کد ۴۱۰ می‌دهد
- [ ] تست OTP با یک شماره واقعی (نیازمند پیکربندی SMS)
- [ ] ارسال یک سفارش آزمایشی تا مرحله پرداخت شبیه‌سازی‌شده و بررسی برچسب «آزمایشی»
- [ ] اجرای دستی کرون و مشاهده خروجی `eli:expire`
- [ ] بررسی دسترسی نوشتن `storage/logs/laravel.log` و `storage/app/private/media`
