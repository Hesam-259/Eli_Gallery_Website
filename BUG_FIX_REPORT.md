# گزارش رفع باگ‌ها — Eli Gallery v1.0.1

**مبنا:** `9bd759e9bd4068e247c5d5aa3bf4ba9ca6fd7e8d` (main / v1.0.0)
**شاخه:** `fix/pre-release-audit`
**تاریخ:** ۲ دی ۱۴۰۵ (۲۴ دسامبر ۲۰۲۶)

> این گزارش نتیجه بازبینی کد و تست خودکار است و **جایگزین تست نفوذ حرفه‌ای (Penetration Test) نیست.**

## باگ‌های تاییدشده و رفع‌شده

### ۱. CRUD پنل مدیر
| مورد | مشکل | اصلاح |
|---|---|---|
| محصولات | فیلدهای `fabric_details`، `care_instructions`، `size_guide`، `badge`، فلگ‌ها و متا در payload بودند ولی اعتبارسنجی نداشتند؛ SKU یکتا نبود؛ قیمت نهایی منفی ممکن بود؛ تصاویر در خطا یتیم می‌ماندند | اعتبارسنجی کامل فرم و تنوع‌ها، یکتایی SKU، رد قیمت نهایی ≤ ۰، تراکنش دیتابیس و پاک‌سازی فایل در خطا، حذف امن تصویر/محصول |
| دسته‌بندی/برند/کالکشن | قوانین ناقص، امکان والد چرخه‌ای | اعتبارسنجی جدا برای هر تب، جلوگیری از والد خود/زیرمجموعه، یکتایی اسلاگ، پاک‌سازی تصویر در خطا |
| بازاریابی | فیلدهای کوپن/کارت هدیه/سطح اعتبارسنجی کامل نداشتند؛ ویرایش کارت هدیه کارت دوم می‌ساخت یا موجودی را بازنشانی می‌کرد؛ ویرایش کوپن شمارنده مصرف را صفر می‌کرد | اعتبارسنجی کامل، ویرایش واقعی کارت هدیه بدون صدور مجدد/بازنشانی موجودی، حفظ `used_count` کوپن، ویرایش سطح وفاداری |
| محتوا | فیلدهای بخش صفحه اصلی/بنر/صفحه/مقاله نامعتبر؛ تغییر `key/type` بخش‌ها ممکن بود؛ HTML خام ذخیره می‌شد | اعتبارسنجی همه فیلدها، URL و مسیر تصویر امن، بی‌اثر کردن `key/type`، پاک‌سازی HTML با allowlist، تاریخ انتشار زمان‌بندی‌شده |
| تنظیمات/ظاهر | کل `$this->form` خام پس از اعتبارسنجی جزئی ذخیره می‌شد؛ `store_closed`، `loyalty_enabled`، `announcement_active` اعتبارسنجی نداشتند | allowlist صریح کلیدها در `SettingsService`، اعتبارسنجی کامل و ارسال فقط فیلدهای مجاز؛ `set()` برای کلید غیرمجاز استثنا می‌دهد |

### ۲. کنترل دسترسی (RBAC)
- فقط مسیرها `*.view` را چک می‌کردند ولی اکشن‌های Livewire تغییردهنده بدون مجوز سرور بودند.
- `AuthorizesAdmin::authorizeAdmin()` اضافه شد و روی همه اکشن‌های تغییردهنده Products، Categories، Marketing، Content، Settings، Appearance، Orders، Inventory، Customers، Support، Staff، Reviews اعمال شد (۴۰۳ برای کاربر فقط‌خواندنی، super-admin بدون تغییر).
- تست مستقیم متدهای Livewire (نه فقط ناوبری) اضافه شد.

### ۳. حریم خصوصی سفارش
- `Admin\Orders::viewOrder()` رویدادهای داخلی را با `update(['is_customer_visible' => true])` عمومی می‌کرد! این خط حذف شد.
- اکشن `addInternalNote` با `is_customer_visible=false` اضافه شد؛ صفحه سفارش مشتری و صفحه نتیجه پرداخت فقط رویدادهای `is_customer_visible=true` را نشان می‌دهند.
- بررسی IDOR: سفارش/نتیجه پرداخت/نشانی/امتیاز/پیوست پشتیبانی/اعلان‌ها فقط برای صاحب حساب.

### ۴. جداسازی تراکنش آزمایشی (Sandbox)
- سیاست صریح: سفارش آزمایشی موجودی واقعی، `sold_count`، سهمیه کوپن، موجودی کارت هدیه و امتیاز واقعی را مصرف نمی‌کند.
- `coupon_usages.is_test` و `gift_card_transactions.is_test` اضافه شد؛ شمارش مصرف کوپن فقط رکوردهای واقعی.
- `LoyaltyService`: `redeem` با پرچم تست فقط دفتر آزمایشی می‌نویسد؛ `refundRedemption`/`earnForOrder`/`completeReferral` تست‌آگاه و idempotent؛ `adjust` با قفل ردیف و جلوگیری از منفی.
- `InventoryService::commitOrder` برای تست رزرو را آزاد می‌کند بدون کسر موجودی؛ `releaseOrder` فقط سفارش واقعی پرداخت‌شده را برگشت می‌زند.
- `PaymentService::simulate` idempotent؛ تکرار callback هیچ اثر دوباره ندارد.

### ۵. مرجوعی، بازگشت وجه و موجودی
- جدول `order_refunds` با کلید یکتای `(order_id, type)` برای جلوگیری از ثبت دوباره بازگشت وجه.
- `approveReturn` / `rejectReturn` / `completeReturn` تراکنشی و idempotent؛ تکمیل مرجوعی وضعیت را به `returned` و سپس `refunded` می‌برد، رویداد و audit ثبت می‌کند، موجودی/کارت هدیه/امتیاز را فقط برای سفارش واقعی برمی‌گرداند و سابقه مصرف کوپن را حفظ می‌کند.
- لغو سفارش پرداخت‌نشده idempotent و تست‌آگاه (آزادسازی رزرو/کوپن تست).

### ۶. ارسال (Shipping)
- `assertEligible()` داخل تراکنش ثبت سفارش: فعال بودن روش، پشتیبانی استان (استان خالی رد می‌شود)، حداقل مبلغ سفارش، محاسبه سمت سرور.
- `Checkout::nextStep` قبل از رفتن به مرحله پرداخت همان قوانین را چک می‌کند؛ خطای ارسال کاربر را به مرحله ۳ برمی‌گرداند.
- روش مختص تهران برای استان دیگر رد می‌شود؛ تست‌های flat/free/quantity/min-order اضافه شد.

### ۷. سبد خرید و تنوع محصول
- محصول دارای تنوع ولی بدون تنوع فعال دیگر «بدون تنوع» فرض نمی‌شود.
- اعتبارسنجی مالکیت تنوع، فعال بودن، موجودی کافی، تعداد مجاز و قیمت نهایی > ۰.
- ادغام سبد مهمان پس از ورود، خطوط نامعتبر را حذف و پیام هشدار برمی‌گرداند؛ هشدار در صفحه سبد و layout نمایش داده می‌شود.

### ۸. امنیت
- **XSS:** `HtmlSanitizer` با DOM و allowlist؛ حذف script/style/iframe، رویدادها و URLهای خطرناک؛ اعمال در ذخیره محتوا و رندر صفحات/مقالات/توضیح محصول.
- **CSP:** هدر nonce-based در `SecurityHeaders`، اتصال به `Vite::useCspNonce` و nonce روی اسکریپت‌ها/استایل‌های inline؛ `script-src` بدون `unsafe-inline` (فقط `unsafe-eval` لازم برای Alpine). قابل سوییچ به Report-Only با `CSP_REPORT_ONLY=true`.
- **نشست مدیر:** `EnforceSessionSecurity` ثبت شد؛ خروج حساب غیرفعال و انقضای نشست مدیر بر اساس `ADMIN_SESSION_MINUTES` (پیش‌فرض ۱۲۰). 2FA پیاده نشده و ادعا نمی‌شود.
- **پیوست‌ها:** مسیر محافظت‌شده `/account/support/attachments/{message}` با بررسی مالکیت مکالمه یا مجوز `support.view`، فقط مسیر `support/`، MIME مجاز، `Content-Disposition: attachment` و `nosniff`؛ حذف لینک base64 عمومی PDF.
- **CSV:** escape مقادیر شروع‌شونده با `= + - @ TAB CR` در خروجی گزارش‌ها.
- **نصب‌کننده:** نوشتن و تایید واقعی فایل قفل با `LOCK_EX`؛ در صورت شکست، مدیر ساخته‌شده حذف و خطا برگردانده می‌شود (fail-closed). نوشتن `.env` هم بررسی می‌شود.
- **بازاریابی:** جدول `campaign_recipients` و جاب `ProcessCampaignRecipients` (تکه‌های ۵۰ نفره، سازگار با صف database و sync)؛ فقط ایمیل اعضای فعال خبرنامه، پیامک فقط مشتریان با `marketing_opt_in=true`، اعلان داخلی؛ وضعیت‌های صادقانه `sent/accepted/logged/failed`؛ لینک لغو عضویت با توکن در ایمیل؛ عدم ارسال دوباره به گیرنده تحویل‌شده؛ گزارش دقیق درایور log.

### ۹. UI / سئو / داده
- فیلتر قیمت کاتالوگ ارقام فارسی/عربی را نرمال می‌کند.
- لینک کالکشن پیش‌فرض صفحه اصلی/سیدر به کالکشن فعال یا `/products` می‌رود (لینک ۴۰۴ حذف شد).
- `favicon.ico` خالی با ICO معتبر ساخته شد و در layoutها لینک شد.
- Structured Data محصول: `priceCurrency: IRR` و قیمت = تومان × ۱۰ (ریال).
- `CSP` و لینک favicon در layoutها؛ نمایش هشدارهای سبد.
- چک‌باکس رضایت بازاریابی در پروفایل مشتری.

### ۱۰. MySQL
- `scripts/gen_mysql_schema.php`: افزودن `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4` به همه جدول‌ها، حذف `START TRANSACTION/COMMIT` گمراه‌کننده از DDL، `SET FOREIGN_KEY_CHECKS=0/1`، توضیح بازیابی در خطای وارد کردن ناقص، تولید مجدد `database/install/eli_schema.sql` (۶۳ جدول، ۵ migration).
- workflow تست MySQL 8 در `.github/workflows/mysql-tests.yml` (migrate/seed، rollback/reset، import SQL دستی، بررسی InnoDB، تست‌ها). **اجرای واقعی این workflow هنوز در محیط ما ممکن نشده و در GitHub باید مشاهده شود.**

## باگ‌های اضافه کشف‌شده و رفع‌شده
- `ShippingMethod::availableForProvince(null)` برای استان خالی `true` برمی‌گرداند؛ اصلاح شد.
- فراخوانی `CartService::issues()` بدون پارامتر در `CartPage` خطا می‌داد؛ اصلاح شد.
- `Campaign::$fillable` فیلدهای `failed_count/logged_count` را نداشت؛ اضافه شد.
- `Admin\Reports` export محصولات فقط `paid_test` را می‌شمرد؛ (گزارش درآمد واقعی جدا از تست است؛ در نسخه بعدی می‌توان گزارش فروش واقعی/تست را تفکیک کرد) — در این نسخه رفتار گزارش‌ها تغییر ساختاری نداده و فقط امنیت CSV اصلاح شد.
- `SettingsService` کش داخلی داشت و پس از `setMany` باید پاک می‌شد؛ تایید شد که می‌شود (`cache = null`).

### ۱۱. سخت‌سازی نهایی وفاداری، مرجوعی، کمپین، گزارش‌ها و نصب‌کننده (migration `2026_12_25_000300_final_hardening`)
- **دفتر امتیاز تغییرناپذیر:** ستون‌های `idempotency_key` (یکتا) و `reversal_of_id`؛ بازگشت امتیاز با ردیف منفی `type=reversal` و سقف موجودی؛ موجودی/مادام‌العمر/سطح از دفتر محاسبه می‌شود؛ انقضا idempotent و رد کردن earn بازگشت‌شده؛ بازگشت امتیاز معرفی یک‌بار و بدون پاداش دوباره در لغو/بازگشت وجه کامل.
- **مرجوعی:** فقط سفارش `delivered` با `delivered_at` داخل `return_window_days` (پیش‌فرض ۷، ۰ غیرفعال)؛ کلید یکتای `(order_id, active_lock)` از مرجوعی فعال هم‌زمان جلوگیری می‌کند؛ رد مرجوعی وضعیت ثبت‌شده `order_status_before` را برمی‌گرداند؛ تکمیل فقط از `approved` مجاز است؛ درخواست ردشده قابل ارسال مجدد است.
- **کمپین:** claim شرطی اتمیک `pending -> processing`، lease ۱۵ دقیقه، claim کهنه `uncertain` و بدون ارسال خودکار؛ خطای گذرا (`ConnectionException`/`TransportExceptionInterface`) برای retry صف بازگردانده می‌شود؛ خطای دائمی `failed`؛ وضعیت `partial` و `uncertain_count`؛ قفل کش برای تکه بعدی.
- **گزارش‌ها:** یک منبع داده `reportData()` برای داشبورد و CSV؛ تفکیک واقعی/آزمایشی در سفارش، درآمد، محصول، کوپن، وفاداری و مشتری؛ درآمد واقعی پرداخت‌شده شامل تست/بازگشت‌شده/لغوشده نیست.
- **نصب‌کننده:** بررسی exit code همه دستورات Artisan؛ mutex غیرمسدودکننده `flock`؛ نوشتن اتمیک قفل + verify پیش از ساخت مدیر؛ پاک‌سازی temp/lock/admin در خطا؛ پیام‌های عمومی.

### ۱۲. باگ‌های پیدا و رفع‌شده در تست مرورگر Playwright
- **صفحه اصلی escape می‌شد:** `Controller::layout()` متن ویو را به `{{ $slot }}` می‌داد و خروجی به‌صورت `&lt;div&gt;` بود؛ اصلاح به `HtmlString` + تست رگرسیون.
- **سرریز افقی هدر در ۳۶۰px (۴۸px):** نام متنی برند در موبایل مخفی شد (`hidden sm:block`).
- **منوی موبایل RTL در عرض ۷۶۸px:** selector `[dir='rtl'] .drawer` روی `.drawer-start` هم اثر می‌گذاشت و drawer بسته داخل viewport می‌آمد؛ با `:not(.drawer-start)` و اصلاح transform/inset رفع شد.
- **`/admin/logs` خطای ۵۰۰ با رویداد ورود:** رابطه `user()` در `LoginEvent` اضافه شد + تست رگرسیون.
- **rollback مایگریشن `final_hardening`:** حذف ایندکس `reversal_of_id` پیش از drop column در `down()` اضافه شد.

### ۱۳. تست و ابزار
- Playwright (`@playwright/test`، `playwright.config.ts`، `tests/e2e/`) و workflow `.github/workflows/browser-tests.yml` اضافه شد.
- Pint روی ۱۷۴ فایل PASS شد؛ `composer.lock` با `composer update --lock --no-install` همگام شد؛ `npm run build` انجام شد.
- workflow MySQL گسترش یافت (migration/seeds/rollback/import دستی SQL/بررسی schema و FK + PHPUnit کامل MySQL + job SQLite) و در GitHub Actions موفق شد.
- **باگ هم‌زمانی MySQL:** `LoyaltyService::balanceForAccount` داخل تراکنش از read معمولی استفاده می‌کرد و در REPEATABLE READ دو redeem هم‌زمان می‌توانستند موفق شوند؛ با locking read روی دفتر اصلاح شد (`ConcurrencyMysqlTest`).
- **rollback کامل SQLite/MySQL:** `disableForeignKeyConstraints` در `down()` اسکیمای پایه، حذف ایندکس‌های `is_test`/`reversal_of_id` پیش از drop column و ایندکس اختصاصی `order_id` برای `return_requests` (رفع خطای 1553 MySQL).

## جمع‌بندی نهایی
- PHPUnit: **۱۱۷ موفق / ۲ skip / ۷۸۸ assertion**
- Playwright: **۸ موفق / ۰ خطا**
- Pint، build، composer validate/audit، npm audit: **موفق**
- MySQL 8 در GitHub Actions: **موفق** (rollback/re-migrate، import SQL، PHPUnit کامل MySQL + SQLite)
- هاست واقعی: **هنوز باید تست شود**


## v1.0.2 — اصلاح دفتر امتیاز، هم‌زمانی و سیاست دارایی محلی

- **بحرانی — برگشت امتیاز مصرف‌شده:** `reverseForOrder()` دیگر به `min(امتیاز, موجودی)` محدود نیست؛ کل امتیاز کسب‌شده سفارش (منهای بخش منقضی‌شده) به‌صورت ردیف `reversal` منفی ثبت می‌شود. بخش مصرف‌شده ابتدا از lotهای باز دیگر FIFO کسر و باقی‌مانده به‌صورت بدهی داخلی نگه داشته می‌شود. تست قدیمی که برگشت صفر را انتظار داشت اصلاح شد.
- **بحرانی — انقضای امتیاز:** `expirePoints()` فقط `points_remaining` lotهای منقضی را منقضی می‌کند؛ امتیاز مصرف‌شده یا برگشت‌خورده دوباره منقضی نمی‌شود. قفل حساب سپس lot و کلید یکتا مانع اجرای هم‌زمان/تکراری است.
- **بالا — هم‌زمانی کمپین:** `finalize()` اکنون ردیف کمپین را قفل می‌کند، leaseهای کهنه را بازیابی می‌کند، وجود هر recipient در وضعیت `pending`/`processing` را دوباره بررسی می‌کند و تا پایان آن‌ها کمپین را `processing` نگه می‌دارد. Job تکراری وضعیت‌های نهایی `sent/partial/failed/logged` را تغییر نمی‌دهد. تست اجرای هم‌پوشان کامل Job روی MySQL اضافه شد.
- **متوسط — مرجوعی:** فقط خطای یکتایی `return_requests_order_id_active_lock_unique` به خطای اعتبارسنجی «درخواست فعال تکراری» تبدیل می‌شود؛ سایر خطاهای پایگاه داده ثبت (log) و دوباره پرتاب می‌شوند و SQL/جزئیات به مشتری نشان داده نمی‌شود.
- **متوسط — وضعیت سفارش در مرجوعی:** `approveReturn()` وجود سفارش، پرداخت‌شده بودن (`paid`/`paid_test`) و وضعیت `shipped`/`delivered` را پیش از تایید بررسی می‌کند؛ `completeReturn()` فقط با وضعیت `return_requested` و پرداخت معتبر ادامه می‌دهد و همه تغییرها تراکنشی و idempotent هستند.
- **سیاست دارایی محلی:** `media_url()` هر URL خارجی/غیرمحلی را به `/images/placeholder.svg` برمی‌گرداند؛ `HtmlSanitizer` تصویر خارجی rich-text را با placeholder محلی جایگزین می‌کند و لینک خارجی `a href` را حفظ می‌کند. دستور `eli:audit-remote-media` گزارش/پاک‌سازی ایمن مقادیر قدیمی بدون دانلود را فراهم می‌کند.
- **PWA:** نسخه `eli-v2`، حذف کش‌های قدیمی، عدم کش مسیرهای خصوصی/نوشتن‌ها و مستندسازی شفاف اینکه سایت کاملاً آفلاین نیست.


## نسخه v1.0.3 — رفع باگ‌ها و استحکام‌سازی

| # | مشکل | علت و محل کد | راه‌حل | تست Regression |
|---|---|---|---|---|
| 1 | حذف کامل Loyalty/Referral با حفظ داده‌های غیرمرتبط | وابستگی‌های Loyalty در `OrderService`, `CartService`, `PaymentService`, مدل‌ها، Livewireهای Admin و Viewها؛ ناسازگاری احتمالی داده‌های قدیمی reversal/lot/referral | حذف کلاس‌ها/Route/View/Setting/Seeder و افزودن Migration `2026_12_27_000500_remove_loyalty.php` (حذف فرزند به والد، Index/FK و Settings؛ SQLite با rebuild جدول customer_profiles) + `eli:loyalty-removal-preflight` | `LoyaltyRemovalMigrationTest` (Preflight read-only، Upgrade از دیتابیس v1.0.2 با داده ناسازگار، حفظ کاربر/سفارش/پرداخت/نظر/موجودی/مبالغ، Rollback/Re-migrate/Retry پس از اجرای ناقص)، تست‌های Checkout/Reports/Sandbox |
| 2 | کمپین در هاست اشتراکی اجرا نمی‌شد یا پس از Crash در processing می‌ماند | `QUEUE_CONNECTION=database` بدون Worker و Recovery زمان‌بندی‌شده؛ Job با CHUNK=50، بدون timeout/backoff و بدون جلوگیری از انباشت Job | CHUNK=10، `$timeout=120`, `$backoff=60`, `retry_after=180`؛ دستور `eli:queue-work` با `flock`؛ دستور `eli:campaign-recover` برای Lease منقضی → `uncertain` و Dispatch مجدد کمپین‌های نیمه‌کاره؛ جلوگیری از Dispatch تکراری با بررسی جدول `jobs` و فقط Jobهای `reserved_at IS NULL`؛ Scheduler هر دقیقه؛ مستندات Cron واقعی | `CampaignQueueTest` (Dispatch واقعی، Worker واقعی، چند Batch، Stale Lease/Crash، Recovery، flock، Job تکراری، SMS uncertain بدون ارسال مجدد)، `ConcurrencyMysqlTest` |
| 3 | Race Condition در OTP و شمارش تلاش/Cooldown | `OtpService::verify` بدون تراکنش/قفل؛ `request` بدون قفل برای حالت نبود رکورد؛ تست‌کد و SMS driver | `DB::transaction` + `lockForUpdate` در verify؛ قفل `GET_LOCK` در MySQL و Cache Lock در سایر درایورها برای request؛ بررسی مجدد Cooldown/مصرف کد/سقف تلاش؛ `SmsResult` برای خطاهای کنترل‌شده؛ عدم ثبت بدنه OTP در لاگ | `OtpServiceTest`، تست‌های چندپردازه‌ای `ConcurrencyMysqlTest` (۴ تست) |
| 4 | تشخیص نادرست نتیجه پیامک (Timeout/خطای واقعی Provider) | `SmsManager` قبلاً `bool` برمی‌گرداند؛ Kavenegar همه Exceptionها را false و FarazSMS فقط HTTP موفق را ملاک می‌گرفت | Value Object `SmsResult` با سه حالت `accepted/rejected/uncertain`؛ بررسی HTTP Status، JSON واقعی، Timeout/Connection، نبود API Key؛ عدم Retry خودکار uncertain؛ درایور log/array در production کنترل‌شده رد می‌شود (بدون 500) | `SmsProviderTest` با `Http::fake` (accepted/rejected/uncertain/Timeout/JSON نامعتبر)، `OtpServiceTest` |
| 5 | ناسازگاری داده‌های قدیمی مرجوعی و نمایش خطای تکراری اشتباه | ممکن است ReturnRequest قدیمی approved باشد ولی Order در `return_requested` نباشد | دستور فقط‌خواندنی `eli:returns-audit {--json}` که شناسه سفارش/درخواست و علت (وضعیت سفارش، پرداخت نامعتبر، سفارش لغوشده) را گزارش می‌کند و هیچ داده‌ای را تغییر نمی‌دهد؛ تست‌های هم‌زمانی/Idempotency تکمیل و Refund | `ReturnsAuditTest`، `ReturnWorkflowTest`, `ReturnExceptionAndStateTest`, `ConcurrencyMysqlTest` |
| 6 | نسخه برنامه و فایل قفل نصب‌کننده هنوز 1.0.1 بود | `config/app.php` و fallback در `InstallController` | به‌روزرسانی به `1.0.3` | تست‌های نصب و بررسی مستقیم |
| 7 | اسکیمای SQL دستی هنوز جدول‌های Loyalty را داشت | `scripts/gen_mysql_schema.php` Migration حذف را در تولید SQL نادیده می‌گرفت | تولید مجدد اسکیمای v1.0.3 بدون ساختار Loyalty/Referral (۵۹ جدول کاربردی + migrations = ۶۰) و بررسی در CI MySQL با Import واقعی | Workflow MySQL: Import SQL + بررسی اطلاعات schema + `migrate --force` |
