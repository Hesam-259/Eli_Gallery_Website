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
  3. پوشه `storage` و `vendor` و فایل `.env` نباید از طریق وب قابل دسترسی باشند.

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

اگر SSH دارید:

```bash
php artisan eli:cache      # config:cache + route:cache + view:cache
```

اگر روی هاست SSH نیست، می‌توانید یک فایل PHP موقت بسازید که `Artisan::call('eli:cache')` را اجرا کند و بلافاصله حذفش کنید، یا از حالت ارتقای نصب‌کننده (`/install?mode=upgrade`) استفاده کنید که همین دستور را اجرا می‌کند.

**نکته:** پس از اجرای `config:cache`، تغییر `.env` تا زمان اجرای مجدد کش اعمال نمی‌شود. اگر بعد از آن `.env` را تغییر دادید، دوباره `eli:cache` را اجرا کنید یا فایل‌های `bootstrap/cache/config.php` و `routes-v7.php` را حذف کنید.

## کرون‌جاب‌ها (واقعی و لازم)

در نسخه v1.0.3 کمپین‌ها از **صف دیتابیس (`QUEUE_CONNECTION=database`) با Job واقعی `ProcessCampaignRecipients`** استفاده می‌کنند و `jobs`/`failed_jobs` بخشی از اسکیمای نصب هستند. جدول `jobs` به‌تنهایی Job را اجرا نمی‌کند؛ **بدون Worker کمپین در وضعیت `queued` می‌ماند.**

روش پیشنهادی: یک خط Cron در DirectAdmin/cPanel با فرکانس هر دقیقه که Scheduler را اجرا می‌کند:

```cron
* * * * * /usr/local/bin/php /home/USER/eli-gallery/artisan schedule:run >> /home/USER/eli-gallery/storage/logs/cron.log 2>&1
```

Scheduler در `routes/console.php` این دستورها را اجرا می‌کند:

| دستور | زمان‌بندی | کار |
|---|---|---|
| `eli:queue-work` | هر دقیقه (`withoutOverlapping`) | اجرای Worker صف `database` تا خالی شدن صف؛ داخل دستور با `flock()` روی `storage/framework/queue-worker.lock` از اجرای هم‌زمان دو Worker جلوگیری می‌شود |
| `eli:campaign-recover` | هر دقیقه (`withoutOverlapping`) | Claimهای منقضی‌شده (`processing` قدیمی‌تر از Lease) را به `uncertain` منتقل می‌کند (بدون ارسال مجدد) و برای کمپین‌های نیمه‌کاره Job جدید می‌سازد |
| `eli:expire` | هر ۱۰ دقیقه | لغو سفارش‌های پرداخت‌نشده منقضی و آزادسازی رزرو موجودی/کارت هدیه/کوپن |

اگر نمی‌خواهید از `schedule:run` استفاده کنید، می‌توانید همین دستورها را مستقیم در Cron بگذارید (مسیر PHP CLI میزبان خود را جایگزین کنید):

```cron
* * * * * flock -n /home/USER/eli-gallery/storage/framework/queue-cron.lock /usr/local/bin/php /home/USER/eli-gallery/artisan eli:queue-work >> /home/USER/eli-gallery/storage/logs/queue.log 2>&1
* * * * * /usr/local/bin/php /home/USER/eli-gallery/artisan eli:campaign-recover >> /home/USER/eli-gallery/storage/logs/campaign-recover.log 2>&1
*/10 * * * * /usr/local/bin/php /home/USER/eli-gallery/artisan eli:expire >> /home/USER/eli-gallery/storage/logs/expire.log 2>&1
```

نکات مهم:

- `eli:queue-work` به‌صورت پیش‌فرض `queue:work database --stop-when-empty --tries=3 --timeout=120 --sleep=1` را اجرا می‌کند؛ یعنی هر بار که Cron آن را صدا می‌زند، Jobهای موجود را تا خالی شدن صف پردازش و سپس خارج می‌شود (**نه یک daemon دائمی**). با `--max-jobs=N` می‌توانید سقف پردازش هر اجرا را محدود کنید.
- Worker با `flock` از هم‌پوشانی دو اجرا جلوگیری می‌کند. اگر `flock` در دسترس نیست، دستور `eli:queue-work` خودش داخلا از `storage/framework/queue-worker.lock` استفاده می‌کند و اجرای دوم پیام «Another queue worker is already running» را چاپ و خارج می‌شود.
- `DB_QUEUE_RETRY_AFTER` پیش‌فرض `180` ثانیه است و باید از `--timeout` (۱۲۰ ثانیه) بزرگ‌تر بماند تا Job رها نشود.
- هر Job حداکثر **۱۰ گیرنده** (`ProcessCampaignRecipients::CHUNK`) را در هر Batch پردازش می‌کند. هر پیامک با `connectTimeout=5` و `timeout=10` ارسال می‌شود؛ بنابراین یک Batch حداکثر حدود ۱۰۰ ثانیه طول می‌کشد و در محدودیت رایج هاست اشتراکی جا می‌شود. برای هاست‌های با محدودیت کمتر از ۱۲۰ ثانیه، `SMS` provider باید پاسخ سریع‌تر بدهد یا مقدار `CHUNK` در کد کاهش یابد.
- اگر Worker وسط پردازش متوقف یا Timeout شود، گیرنده در وضعیت `processing` با Lease ۱۵ دقیقه‌ای می‌ماند. Jobهای بعدی یا دستور `eli:campaign-recover` پس از پایان Lease آن را به `uncertain` منتقل می‌کنند و **هرگز به‌صورت خودکار دوباره پیامک نمی‌فرستند** (چون Providerهای پیامک Idempotency Key ندارند و ممکن است پیام قبلا پذیرفته شده باشد). مدیر می‌تواند پس از بررسی دستی وضعیت را پیگیری کند.
- کمپین فقط زمانی نهایی (`sent`/`partial`/`failed`/`logged`) می‌شود که هیچ گیرنده `pending` یا `processing` باقی نمانده باشد. Job تکراری یا اجرای مجدد پس از نهایی شدن، وضعیت نهایی را تغییر نمی‌دهد.
- درایور `log`/`array` در production به‌صورت کنترل‌شده رد می‌شود و واقعا پیامک ارسال نمی‌کند؛ درایورهای واقعی (`kavenegar`/`farazsms`) بدون API Key نتیجه «ردشده» کنترل‌شده برمی‌گردانند.

## درایور SMS و OTP

- `SMS_DRIVER=log` فقط برای توسعه/تست است. در `APP_ENV=production` این درایور (و `array`) غیرفعال است: کاربر پیام خطای کنترل‌شده می‌بیند و هیچ ۵۰۰ یا ارسال جعلی رخ نمی‌دهد.
- برای ارسال واقعی، `SMS_DRIVER=kavenegar` یا `farazsms` و کلید/شماره فرستنده را در `.env` تنظیم کنید. این پروژه در این نسخه هیچ ارسال واقعی را تست یا فعال نکرده است.
- نتیجه ارسال سه‌حالته است: `accepted` (تاییدشده)، `rejected` (رد قطعی/پیکربندی نامعتبر) و `uncertain` (Timeout، قطع اتصال، پاسخ ناقص یا ۵xx). در حالت `uncertain` هیچ Retry خودکار انجام نمی‌شود.

## پشتیبان‌گیری خودکار

روش پیشنهادی: Backup در پنل DirectAdmin برای فایل‌ها و پایگاه داده + یک کرون هفتگی برای پشتیبان دیتابیس با `mysqldump`. جزئیات در [BACKUP.md](BACKUP.md). **قبل از ارتقای v1.0.3 حتما از پایگاه داده پشتیبان بگیرید**؛ Migration حذف Loyalty داده‌های امتیاز/معرفی را حذف می‌کند و Rollback آن فقط ساختار خالی را برمی‌گرداند، نه داده‌ها.

## چک‌لیست پس از استقرار

- [ ] باز شدن صفحه اصلی با HTTPS و نمایش فونت‌ها و تصاویر
- [ ] باز شدن `/admin/login` و ورود با حساب مدیر ساخته‌شده در نصب
- [ ] حذف `INSTALL_KEY` از `.env` و تست اینکه `/install` کد ۴۱۰ می‌دهد
- [ ] تست OTP با یک شماره واقعی (نیازمند پیکربندی SMS واقعی)
- [ ] ارسال یک سفارش آزمایشی تا مرحله پرداخت شبیه‌سازی‌شده و بررسی برچسب «آزمایشی»
- [ ] اجرای دستی `php artisan schedule:run` یا `eli:queue-work` و مشاهده خروجی
- [ ] ارسال یک کمپین آزمایشی و بررسی جدول `jobs`، وضعیت گیرندگان و نهایی شدن کمپین پس از اجرای Worker
- [ ] بررسی دسترسی نوشتن `storage/logs/laravel.log`، `storage/framework/queue-worker.lock` و `storage/app/private/media`
