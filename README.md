# الی گالری | Eli Gallery

فروشگاه اینترنتی پوشاک و استایل ایرانی با Laravel 13، Livewire 4، Blade و Tailwind CSS 4.
رابط کاربری کاملاً فارسی و راست‌به‌چپ، تقویم جلالی، مبالغ به تومان (عدد صحیح)، احراز هویت با رمز یک‌بارمصرف پیامکی و پنل مدیریت با دسترسی‌های نقش‌محور.

> **هشدار مهم درباره پرداخت:** در این نسخه فقط **درگاه پرداخت آزمایشی (شبیه‌سازی‌شده)** وجود دارد. هیچ تراکنش واقعی انجام نمی‌شود، همه سفارش‌ها با برچسب «آزمایشی» ثبت می‌شوند و در «درآمد واقعی» گزارش‌ها محاسبه نمی‌شوند. برای فعال‌سازی پرداخت واقعی باید یک آداپتور درگاه جدید نوشته شود.

> **پرداخت واقعی و پیامک واقعی در نسخه ۱.۰.۴ فعال نیستند.** ارسال واقعی پیامک نیازمند تنظیم کلید سرویس‌دهنده است و درگاه پرداخت فقط شبیه‌سازی است.

## دانلود نسخه تولید (۱.۰.۴)

- **بسته انتشار v1.0.4 (برای استقرار روی هاست اشتراکی):** [dist/eli-gallery-v1.0.4.zip](dist/eli-gallery-v1.0.4.zip)
- **چک‌سام SHA-256 بسته:** [dist/eli-gallery-v1.0.4.zip.sha256](dist/eli-gallery-v1.0.4.zip.sha256)
- **یادداشت انتشار v1.0.4:** [RELEASE_NOTES_v1.0.4.md](RELEASE_NOTES_v1.0.4.md)
- **گزارش نهایی QA v1.0.4:** [FINAL_QA_REPORT_v1.0.4.md](FINAL_QA_REPORT_v1.0.4.md)
- **بسته‌های قبلی (حفظ‌شده):** [v1.0.3](dist/eli-gallery-v1.0.3.zip) و [v1.0.2](dist/eli-gallery-v1.0.2.zip)
- **گزارش تاریخی v1.0.2:** [FINAL_QA_REPORT.md](FINAL_QA_REPORT.md)
- **سیاست دارایی محلی و ایران:** بخش Self-hosted Assets and Iran Connectivity Resilience در [HOSTING_REQUIREMENTS.md](HOSTING_REQUIREMENTS.md)
- **گزارش رفع باگ‌ها:** [BUG_FIX_REPORT.md](BUG_FIX_REPORT.md)
- **نسخه‌های قبلی (حفظ‌شده و دست‌نخورده):** [dist/eli-gallery-v1.0.2.zip](dist/eli-gallery-v1.0.2.zip)، [dist/eli-gallery-v1.0.1.zip](dist/eli-gallery-v1.0.1.zip) و [dist/eli-gallery-v1.0.0.zip](dist/eli-gallery-v1.0.0.zip)
- **اسکیمای پایگاه داده (MySQL):** [database/install/eli_schema.sql](database/install/eli_schema.sql)

بسته ZIP برای استقرار روی هاست اشتراکی است و شامل `vendor/` و فایل‌های build شده `public/build` است. مخزن سورس برای توسعه، بازبینی و اجرای تست است.

برای بررسی سالم بودن بسته پس از دانلود:

```bash
sha256sum eli-gallery-v1.0.4.zip
# خروجی باید برابر با مقدار داخل فایل eli-gallery-v1.0.4.zip.sha256 باشد
```

یا اگر فایل `.sha256` را کنار ZIP دانلود کردید:

```bash
sha256sum -c eli-gallery-v1.0.4.zip.sha256
```

## لینک‌های مهم

| موضوع | لینک |
|---|---|
| نصب گام‌به‌گام | [docs/INSTALLATION.md](docs/INSTALLATION.md) |
| استقرار روی هاست اشتراکی | [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) |
| سازگاری با هاست (SpaceIran/DirectAdmin) | [docs/HOSTING_COMPATIBILITY.md](docs/HOSTING_COMPATIBILITY.md) |
| پیش‌نیازهای هاست | [docs/HOSTING_REQUIREMENTS.md](docs/HOSTING_REQUIREMENTS.md) |
| گزارش تست | [TEST_REPORT.md](TEST_REPORT.md) |
| تست مرورگر | `npm run build && npx playwright test` (Playwright/Chromium؛ جزئیات در [docs/TESTING.md](docs/TESTING.md)) |
| گزارش امنیتی | [SECURITY_REPORT.md](SECURITY_REPORT.md) |
| گزارش رفع باگ‌ها | [BUG_FIX_REPORT.md](BUG_FIX_REPORT.md) |
| گزارش نهایی QA | [FINAL_QA_REPORT.md](FINAL_QA_REPORT.md) |
| رفع اشکال | [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) |
| بسته انتشار | [dist/eli-gallery-v1.0.0.zip](dist/eli-gallery-v1.0.0.zip) |
| اسکیمای SQL | [database/install/eli_schema.sql](database/install/eli_schema.sql) |

## امکانات

- **فروشگاه:** صفحه اصلی بخش‌بندی‌شده و قابل مدیریت، دسته‌بندی، کالکشن، جستجو با نرمال‌سازی فارسی (ی/ك/نیم‌فاصله/اعداد)، فیلتر و مرتب‌سازی، صفحه محصول با تنوع رنگ و سایز، علاقه‌مندی‌ها، بازدیدهای اخیر، نظرات (با تایید مدیر)، مجله، صفحات ثابت، رهگیری سفارش
- **سبد خرید و سفارش:** سبد مهمان و کاربر، ادغام پس از ورود، کد تخفیف (دستی و خودکار)، کارت هدیه، رزرو موجودی ۳۰ دقیقه‌ای، لغو خودکار سفارش پرداخت‌نشده (بدون سیستم امتیاز وفاداری)
- **حساب کاربری:** ورود با OTP، پروفایل، نشانی‌ها، سفارش‌ها، درخواست مرجوعی، اعلان‌ها، امنیت و ابطال نشست‌ها، گفتگوی پشتیبانی با پیوست
- **پنل مدیریت (`/admin`):** داشبورد، محصولات، دسته‌بندی/برند/کالکشن، انبار و گردش موجودی، سفارش‌ها و مرجوعی‌ها، مشتریان، بازاریابی (کوپن، کارت هدیه، کمپین با صف واقعی، خبرنامه)، پشتیبانی، نظرات، محتوا، ظاهر و سه پوسته، مدیران و نقش‌ها، گزارش‌ها با خروجی CSV، رویدادها، تنظیمات
- **فنی:** ۳ پوسته (روشن/تاریک/امضای الی)، فونت وزیرمتن و Playfair به‌صورت محلی، PWA با Service Worker و صفحه آفلاین، SEO (sitemap، JSON-LD با قیمت IRR، متا)، هدرهای امنیتی، احترام به `prefers-reduced-motion`، نصب‌کننده وب با کلید یک‌بارمصرف و قفل پس از نصب، صف دیتابیس با Worker کرون و قفل flock، OTP اتمیک با قفل ردیف/GET_LOCK

## پیش‌نیازها

- PHP 8.3 یا بالاتر (8.4 تست شده) با افزونه‌های `pdo_mysql`, `mbstring`, `openssl`, `gd`, `fileinfo`, `zip`, `tokenizer`, `xml`, `ctype`, `curl`
- MySQL 8 یا MariaDB 10.4+
- وب‌سرور با داکیومنت‌روت روی پوشه `public/` (Apache/LiteSpeed در هاست اشتراکی کافی است)
- بدون نیاز به Node، Composer یا SSH روی هاست تولیدی (بسته انتشار شامل `vendor` و فایل‌های build است)

## نصب سریع روی هاست اشتراکی

1. فایل ZIP بسته انتشار را در هاست از حالت فشرده خارج کنید (مثلا در `~/eli-gallery`).
2. داکیومنت‌روت دامنه را روی `eli-gallery/public` تنظیم کنید.
3. فایل `.env.example` را به `.env` کپی و مقادیر پایگاه داده، `APP_URL` و `INSTALL_KEY` را وارد کنید.
4. مرورگر را روی `https://دامنه/install` باز کنید، کلید نصب را وارد کنید و حساب مدیر ارشد را بسازید.
5. پس از پیام موفقیت، `INSTALL_KEY` را از `.env` حذف کنید و `storage/` را قابل نوشتن نگه دارید.
6. یک کرون‌جاب هر دقیقه برای `php artisan schedule:run` تنظیم کنید (صف کمپین با `eli:queue-work` و بازیابی با `eli:campaign-recover`؛ همچنین `eli:expire` هر ۱۰ دقیقه).

راهنمای کامل: [docs/INSTALLATION.md](docs/INSTALLATION.md) و [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)

## مستندات

| سند | موضوع |
|---|---|
| [docs/INSTALLATION.md](docs/INSTALLATION.md) | نصب گام‌به‌گام، نصب با SQL دستی، ارتقا |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | استقرار روی هاست اشتراکی، کرون، صف، بهینه‌سازی |
| [docs/HOSTING_COMPATIBILITY.md](docs/HOSTING_COMPATIBILITY.md) | سازگاری با SpaceIran/DirectAdmin |
| [docs/HOSTING_REQUIREMENTS.md](docs/HOSTING_REQUIREMENTS.md) | پیش‌نیازهای دقیق و محدودیت‌ها |
| [docs/DATABASE.md](docs/DATABASE.md) | جدول‌ها، روابط، قواعد داده |
| [docs/SECURITY.md](docs/SECURITY.md) | امنیت، دسترسی‌ها، گزارش امنیتی |
| [docs/TESTING.md](docs/TESTING.md) | تست‌ها و آنچه تست نشده |
| [docs/BACKUP.md](docs/BACKUP.md) | پشتیبان‌گیری و بازیابی |
| [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) | رفع اشکال‌های رایج |
| [docs/CHANGELOG.md](docs/CHANGELOG.md) | تغییرات نسخه ۱.۰.۰ |
| [PROJECT_STATUS.md](PROJECT_STATUS.md) | وضعیت واقعی پروژه |
| [TEST_REPORT.md](TEST_REPORT.md) | گزارش اجرای تست‌ها |
| [SECURITY_REPORT.md](SECURITY_REPORT.md) | گزارش بررسی امنیتی |
| [DECISIONS.md](DECISIONS.md) | تصمیم‌های معماری |
| [CONTINUE_HERE.md](CONTINUE_HERE.md) | ادامه کار در آینده |

## داده‌های نمایشی (فقط توسعه)

`php artisan migrate:fresh --seed` در محیط غیر production داده‌های نمونه می‌سازد (۱۲ محصول، مشتری آزمایشی `09120000000`، مدیر `admin@eli.test` / `Admin@12345`، کد تخفیف `WELCOME10`، کارت هدیه `TESTGIFT`). این داده‌ها هرگز نباید روی سایت واقعی بارگذاری شوند؛ نصب‌کننده فقط `CoreSeeder` را اجرا می‌کند.

## مجوز

کد اختصاصی این پروژه برای الی گالری تهیه شده است. کتابخانه‌های شخص ثالث تابع مجوز خود هستند (Laravel: MIT، Livewire: MIT، Vazirmatn: OFL، Playfair Display: OFL).
