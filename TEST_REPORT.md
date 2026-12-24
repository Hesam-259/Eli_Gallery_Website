# گزارش تست — Eli Gallery v1.0.1

## اجرای نهایی (بازبینی کامل v1.0.1)

### PHPUnit
- دستور: `php artisan test --compact`
- محیط: PHP 8.4.23، PHPUnit 12، SQLite `:memory:`، `QUEUE_CONNECTION=sync`، `MAIL_MAILER=array`
- نتیجه: **۱۱۷ تست موفق، ۲ skipped، ۷۸۸ assertion، ۰ خطا** (حدود ۴۱ ثانیه)
- ۲ تست skip شده فقط `ConcurrencyMysqlTest` است که به MySQL واقعی و `pcntl` نیاز دارد و در workflow MySQL اجرا می‌شود.

### Playwright (Chromium)
- دستور: `npx playwright test`
- محیط: سرور PHP داخلی روی `127.0.0.1:8123` با SQLite موقت `/tmp/eli_playwright.sqlite`، `APP_ENV=local`، `OTP_TEST_CODE=123456`، `PAYMENT_TEST_MODE=true`، `SMS_DRIVER=log`، `MAIL_MAILER=log`؛ `workers=1`
- نتیجه: **۸ تست موفق، ۰ خطا** (حدود ۲.۵ دقیقه)
- پوشش:
  - `01-storefront.spec.ts`: ۵ viewport (۳۶۰/۳۹۰/۷۶۸/۱۰۲۴/۱۴۴۰)، `dir=rtl` و `lang=fa`، عنوان، تصاویر واقعی، سوئیچ پوسته light/dark/signature از API واقعی، منوی موبایل/ناوبری دسکتاپ، سرریز افقی، لیست محصول، صفحه محصول و افزودن به سبد (toast)، سبد خرید؛ تست لینک‌های داخلی صفحه اصلی و favicon.
  - `02-customer.spec.ts`: ورود OTP با کد آزمایشی، نمایش راهنمای حالت آزمایشی، ذخیره پروفایل، ارسال پیام پشتیبانی با آپلود تصویر واقعی، بررسی دسترسی پیوست خصوصی (مهمان ۳۰۲ به login، مشتری دیگر ۴۰۳، صاحب ۲۰۰)، ۴ مرحله تسویه‌حساب، پرداخت آزمایشی موفق، مشاهده سفارش در حساب.
  - `03-admin.spec.ts`: ورود مدیر، داشبورد، ۲۰۰ بودن همه بخش‌های مدیریت، CRUD محصول (ساخت/ویرایش/حذف با تنوع)، CRUD دسته، تعدیل موجودی، تغییر وضعیت سفارش ایجادشده توسط تست مشتری، ساخت کوپن، خطای اعتبارسنجی تنظیمات، ذخیره فرم ظاهر.
  - بررسی خطاهای کنسول، `pageerror`، request failed، پاسخ‌های HTTP خطا و نقض CSP در همه تست‌ها.
- محدودیت: تست‌ها روی Chromium headless اجرا شدند؛ Safari/Firefox و دستگاه واقعی پوشش داده نشده‌اند. در CI با `npx playwright install --with-deps chromium` واکشن `Browser Tests (Playwright)` اجرا می‌شود.

### سایر بررسی‌ها
- `npm run build`: موفق.
- `composer validate --no-check-publish`: معتبر؛ lock همگام شد.
- `composer audit`: بدون advisory.
- `npm audit`: ۰ آسیب‌پذیری.
- `vendor/bin/pint --test`: PASS (۱۷۴ فایل).
- Migration/rollback/re-migrate روی SQLite موقت: موفق.

### انجام‌نشده / مسدود
- **MySQL 8 در GitHub Actions با موفقیت اجرا شد:** workflow `.github/workflows/mysql-tests.yml` شامل migration/seed، full `migrate:reset` + re-migrate + seed، import دستی `eli_schema.sql`، بررسی جدول‌ها/ستون‌ها/ایندکس‌های یکتا/FK، PHPUnit کامل روی MySQL 8 (شامل `ConcurrencyMysqlTest`) و job SQLite — هر دو job موفق. run: https://github.com/Hesam-259/Eli_Gallery_Website/actions/runs/51579745948
- Playwright در GitHub Actions نیز موفق بود: https://github.com/Hesam-259/Eli_Gallery_Website/actions/runs/51579745912
- تست صف/کرون و هاست واقعی، تست ارسال واقعی پیامک/ایمیل و درگاه پرداخت واقعی.
- تست بار و Penetration Test حرفه‌ای.

## باگ‌های پیدا و رفع‌شده در این دور

1. `Controller::layout()` خروجی ویو را escape می‌کرد و صفحه اصلی به‌صورت متن `&lt;div&gt;` نمایش داده می‌شد؛ اصلاح به `HtmlString` + تست رگرسیون.
2. هدر موبایل در ۳۶۰px ۴۸px سرریز افقی داشت؛ نام متنی برند در موبایل پنهان شد.
3. منوی موبایل RTL در عرض ۷۶۸px (که عرض drawer به ۴۳۰px محدود می‌شود) به‌علت اعمال اشتباه selector `.drawer` روی `.drawer-start` بخشی از صفحه را می‌پوشاند؛ اصلاح CSS selector/inset/transform.
4. `/admin/logs` وقتی رویداد ورود وجود داشت به‌علت نبود رابطه `LoginEvent::user()` خطای ۵۰۰ می‌داد؛ رابطه اضافه و تست رگرسیون اضافه شد.
5. `down()` مایگریشن `final_hardening` پیش از حذف ستون `reversal_of_id` ایندکس آن را حذف نمی‌کرد و rollback در SQLite خطا می‌داد؛ اصلاح و تست rollback/re-migrate.
6. **هم‌زمانی امتیاز در MySQL:** خواندن موجودی با SELECT معمولی داخل تراکنش SQLite درست بود اما در MySQL با REPEATABLE READ هر دو درخواست هم‌زمان ۳۰۰ امتیاز را موفق می‌کردند؛ خواندن دفتر با `lockForUpdate()` اصلاح شد و `ConcurrencyMysqlTest` در CI موفق شد.
7. **rollback روی MySQL/کامل:** حذف FK-safe جدول‌ها (`disableForeignKeyConstraints`)، حذف ایندکس‌های `is_test` و `reversal_of_id` پیش از drop column، و ایندکس اختصاصی `order_id` برای قفل مرجوعی تا MySQL در حذف ایندکس یکتای مرجوعی خطای 1553 ندهد.

## باگ‌های دورهای پیشین (خلاصه)
- slug فارسی در `DemoSeeder`، منطق `LoyaltyService::realBalance`، `SearchBox::submit`، انتقال `AuditService`، `Login::verify`، لایوت ویوها، `$menuCategories`، `Staff::save`، ترتیب بررسی قفل نصب‌کننده، `Order::is_test()`، `ShippingMethod` برای استان خالی، `CartService::issues()`، `Campaign::$fillable`.

## باگ‌های باز / محدودیت‌ها
- 2FA مدیر پیاده‌سازی نشده است.
- درگاه پرداخت واقعی و SMS واقعی فعال نیستند (عمدی).
- MySQL 8 در CI اجرا و تایید شد؛ هاست واقعی هنوز اجرا نشده است.
