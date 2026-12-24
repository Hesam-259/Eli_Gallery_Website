# گزارش تست

## گزارش اجرای نسخه ۱.۰.۱ (به‌روزرسانی)

- دستور: `php artisan test`
- محیط: PHP 8.4.23، PHPUnit 12، SQLite `:memory:`، `QUEUE_CONNECTION=sync`، `MAIL_MAILER=array`
- نتیجه: **۷۸ تست موفق، ۴۸۰ assertion، ۰ خطا** (~۱۵ ثانیه)
- تست‌های جدید: `RbacTest`، `OrderPrivacyTest`، `SandboxIsolationTest`، `ShippingAndCartTest`، `AdminCrudSecurityTest`، `SecurityHardeningTest`، `MarketingCampaignTest`.
- بررسی‌ها: `route:list` ۶۸ مسیر؛ `view:cache` موفق؛ `composer audit` بدون advisory؛ `npm audit` صفر آسیب‌پذیری؛ `composer validate` فقط هشدار قدیمی بودن lock پایه؛ Pint چند خطای سبکی در کد پایه/جدید گزارش کرد (خطای عملکردی نیست).
- **انجام نشد:** تست MySQL 8 واقعی (workflow در `.github/workflows/mysql-tests.yml` آماده است)، تست مرورگر/Playwright، تست صف/کرون و هاست واقعی، تست ارسال واقعی پیامک/ایمیل. این موارد به‌صراحت پوشش‌داده‌نشده باقی می‌مانند.


## اجرای خودکار

- دستور: `php artisan test`
- محيط: PHP 8.4.23، PHPUnit 12، SQLite `:memory:`، `APP_ENV=testing`، `CACHE_STORE=array`، `SESSION_DRIVER=array`، `MAIL_MAILER=array`، `QUEUE_CONNECTION=sync`
- نتیجه: **۴۴ تست موفق، ۱۹۲ assertion، ۰ خطا** (آخرین اجرا پس از همه تغییرات کد)

| گروه | تعداد تست | نمونه پوشش |
|---|---|---|
| Unit — Persian/Jalali | ۵ | نرمال‌سازی «ي/ك»، ارقام، موبایل، تبدیل جلالی ۱۴۰۳/۰۱/۰۱، قالب‌بندی |
| Example | ۱ | صفحه اصلی با پایگاه داده خالی |
| Storefront | ۸ | صفحات عمومی، جستجوی فارسی، sitemap، ریدایرکت مهمان، ۴۰۳ مشتری در پنل، ۲۰۰ هر ۱۵ صفحه مدیریت (شامل ۳۰۴؟ — در تست ۱۵ مسیر بررسی شد) |
| LoginFlow | ۵ | OTP موفق/ناموفق، موبایل نامعتبر، مدیر در مسیر مشتری، حساب غیرفعال |
| CartCheckout | ۷ | سبد، موجودی، کوپن، پرداخت موفق/ناموفق/منقضی، idempotency، امتیاز/کوپن پس از لغو، صفحه پرداخت و مجوز دسترسی |
| InstallerAndReview | ۷ | کلید نصب، نصب کامل + قفل + ۴۱۰، ورود مدیر، محدودیت نقش، تایید نظر، جداسازی گفتگو، تغییر وضعیت سفارش |
| AdminActions | ۹ | تنظیمات، ظاهر، پشتیبانی/یادداشت داخلی، محتوای صفحه اصلی، مدیران/نقش‌ها، محصول، audit |

## تست دستی سرور محلی

با `php -S 127.0.0.1:8011 -t public public/index.php` و پایگاه داده SQLite محلی (`migrate:fresh --seed`):

| مسیر | کد | نتیجه |
|---|---|---|
| `/` | 200 | HTML با `lang="fa" dir="rtl"` و ارجاع به build |
| `/products` | 200 | — |
| `/search?q=پیراهن` | 200 | — |
| `/cart` | 200 | — |
| `/login` | 200 | — |
| `/blog` | 200 | — |
| `/pages/about` | 200 | — |
| `/track` | 200 | — |
| `/sitemap.xml` | 200 | — |
| `/admin/login` | 200 | — |
| `/install` | 503 | کلید نصب در `.env` محلی تنظیم نشده (رفتار مورد انتظار) |
| `/build/manifest.json` | 200 | — |
| `/images/demo/hero.jpg` | 200 | — |

## تست‌هایی که انجام نشده است

- مرورگر واقعی (Playwright/Chrome) برای تعامل‌ها، سه پوسته، منوی موبایل، درایور سبد، PWA و بررسی بصری
- MySQL واقعی (migration و import فایل SQL)
- هاست واقعی DirectAdmin/SpaceIran (داکیومنت‌روت، مجوزها، کرون، HTTPS)
- ارسال واقعی SMS با Kavenegar/FarazSMS
- فرم‌های همه بخش‌های پنل (ساخت محصول با آپلود تصویر، انبار، بازاریابی) از طریق UI
- بار و امنیت

## باگ‌هایی که حین تست پیدا و رفع شد

1. slug فارسی محصولات در `DemoSeeder` خالی می‌شد و خطای «Undefined array key» می‌داد (اندیس حلقه اشتباه بود).
2. `LoyaltyService::realBalance` تراکنش `redeem` را به‌جای کسر، اضافه می‌کرد (خطای مهم؛ اصلاح شد و تست شد).
3. `SearchBox::submit` در متد void مقدار برمی‌گرداند (Fatal error).
4. `AuditService` داخل فایل `NotificationService.php` تعریف شده بود و با autoload پیدا نمی‌شد؛ به فایل مستقل منتقل شد.
5. `Login::verify` از `request()->session()->regenerate()` در Livewire استفاده می‌کرد که در تست/درخواست Livewire خطا می‌داد؛ به `session()->regenerate()` تغییر یافت.
6. ویوهای صفحه اصلی، صفحه ثابت، مجله، رهگیری، پرداخت و نتیجه بدون لایوت رندر می‌شدند؛ با متد `Controller::layout()` در لایوت مشترک قرار گرفتند.
7. صفحه اصلی به `$menuCategories` نیاز داشت که composer فقط روی لایوت اجرا می‌شد؛ composer扩展到 `store.home` هم اعمال شد.
8. `Staff::save` وقتی چک‌باکس «فعال» علامت نمی‌خورد خطای «Undefined array key is_active» می‌داد.
9. نصب‌کننده در درخواست POST بعد از نصب به‌جای ۴۱۰ ابتدا کلید را بررسی می‌کرد؛ ترتیب بررسی اصلاح شد.
10. ویوها `Order::is_test()` را صدا می‌زدند در حالی که متد `isTest()` است.
