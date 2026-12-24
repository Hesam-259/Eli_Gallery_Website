# گزارش نهایی QA و امنیت — Eli Gallery v1.0.1

**پایه:** `9bd759e9bd4068e247c5d5aa3bf4ba9ca6fd7e8d` (v1.0.0)
**شاخه:** `fix/pre-release-audit` / PR #1
**Commit نهایی PR:** `55b448f7a7cf9b2044c98d2d60586427053d727c`
**Merge commit در main:** `6377ad96362ae2903ddcc0bf2118c3c6b1519815`

## نتیجه اجرای بررسی‌ها

| بررسی | دستور | نتیجه |
|---|---|---|
| تست خودکار کامل (PHPUnit) | `php artisan test --compact` | **۱۱۷ تست موفق، ۲ skipped (فقط MySQL concurrency)، ۷۸۸ assertion، ۰ خطا** (PHP 8.4.23، SQLite `:memory:`) |
| تست مرورگر (Playwright/Chromium) | `npx playwright test` | **۸ تست موفق، ۰ خطا** — ۵ viewport (۳۶۰/۳۹۰/۷۶۸/۱۰۲۴/۱۴۴۰)، RTL، سه پوسته light/dark/signature، صفحه اصلی/محصول/سبد، ورود OTP آزمایشی، پروفایل، پشتیبانی با پیوست خصوصی، تسویه‌حساب و پرداخت آزمایشی، پنل مدیر (همه بخش‌ها، CRUD محصول/دسته، انبار، تغییر وضعیت سفارش، کوپن، اعتبارسنجی تنظیمات، فرم ظاهر)؛ بررسی خطای کنسول، درخواست ناموفق، CSP و سرریز افقی |
| بیلد asset | `npm run build` | موفق؛ `public/build/manifest.json` به‌روزرسانی شد |
| اعتبار composer | `composer validate --no-check-publish` | **معتبر** (lock با `composer update --lock --no-install` همگام شد؛ هیچ وابستگی ارتقا نیافت) |
| آسیب‌پذیری PHP | `composer audit` | **هیچ advisory امنیتی یافت نشد** |
| آسیب‌پذیری JS | `npm audit` | **۰ آسیب‌پذیری** |
| Pint | `vendor/bin/pint --test` | **PASS — ۱۷۴ فایل** |
| Migration / rollback / re-migrate | SQLite موقت + MySQL 8 در CI | `migrate:fresh --seed`، `migrate:reset` کامل، `migrate` و `db:seed` در هر دو SQLite و MySQL موفق |
| MySQL 8 واقعی | GitHub Actions | **موفق** — اجرای کامل `.github/workflows/mysql-tests.yml` (migration/seed، full reset/re-migrate، import دستی `eli_schema.sql`، بررسی جدول‌ها/ستون‌ها/ایندکس‌ها/FK، PHPUnit کامل روی MySQL 8 + job SQLite): https://github.com/Hesam-259/Eli_Gallery_Website/actions/runs/51580720223 |
| Playwright در CI | GitHub Actions | **موفق** — `.github/workflows/browser-tests.yml`: https://github.com/Hesam-259/Eli_Gallery_Website/actions/runs/51580720229 |
| دیپلوی واقعی هاست اشتراکی | — | انجام نشد (نیازمند هاست واقعی) |

## پوشش تست‌های جدید این دور

- `tests/Feature/LoyaltyReversalTest.php`: دفتر امتیاز تغییرناپذیر با `idempotency_key` یکتا، بازگشت امتیاز خرید/معرفی در لغو و بازگشت وجه کامل، سقف موجودی، محاسبه موجودی/مادام‌العمر/سطح از دفتر، انقضای idempotent.
- `tests/Feature/ReturnWorkflowTest.php`: پنجره مرجوعی پس از تحویل (`return_window_days`)، فقط سفارش تحویل‌شده/پرداخت‌شده، جلوگیری از مرجوعی فعال هم‌زمان با کلید یکتا، رد و ارسال مجدد، تکمیل فقط پس از تایید، بازگردانی وضعیت قبلی در رد.
- `tests/Feature/CampaignConcurrencyTest.php`: claim اتمیک گیرنده، lease ۱۵ دقیقه، تبدیل claim کهنه به `uncertain` بدون ارسال خودکار، خطای گذرا برای retry صف، خطای دائمی `failed`، شمارنده `uncertain_count` و وضعیت `partial`.
- `tests/Feature/ReportsSeparationTest.php`: یک منبع داده مشترک برای داشبورد و CSV؛ جداسازی واقعی/آزمایشی در سفارش، درآمد، محصول، کوپن، وفاداری و مشتری.
- `tests/Feature/InstallerSafetyTest.php`: بررسی exit code دستورات Artisan، قفل `flock` غیرمسدودکننده، نوشتن اتمیک قفل، پاک‌سازی فایل موقت/قفل/مدیر در خطا، پیام عمومی.
- `tests/Feature/AuthorizationAuditTest.php`: بررسی مجوز سرور همه اکشن‌های تغییردهنده Livewire برای نقش analyst (۴۰۳)، دسترسی super-admin، عدم افشای یادداشت داخلی در پیوست/خواندن پشتیبانی، نادیده گرفتن سفارش آزمایشی در نشان خرید تاییدشده.
- `tests/Feature/ConcurrencyMysqlTest.php`: تست هم‌زمانی واقعی MySQL (روی SQLite skip؛ در workflow MySQL اجرا می‌شود).
- `tests/e2e/01-storefront.spec.ts`، `02-customer.spec.ts`، `03-admin.spec.ts` + `helpers.ts`.

## باگ‌های واقعی که در تست مرورگر پیدا و رفع شد

1. **صفحه اصلی escape می‌شد:** `Controller::layout()` متن HTML را به‌صورت رشته خام به `{{ $slot }}` می‌داد؛ خروجی `&lt;div&gt;` بود. اصلاح: `HtmlString` در `Controller::layout()` + تست رگرسیون در `StorefrontTest`.
2. **سرریز افقی هدر در ۳۶۰px:** نام برند در هدر موبایل باعث ۴۸px سرریز می‌شد؛ نام متنی در عرض‌های کوچک با `hidden sm:block` پنهان شد.
3. **منوی موبایل در ۷۶۸px بخشی از صفحه را می‌پوشاند:** selector `[dir='rtl'] .drawer` روی `.drawer-start` هم اعمال می‌شد و drawer بسته را داخل viewport می‌آورد؛ با `:not(.drawer-start)` و اصلاح inset/transform رفع شد.
4. **صفحه `/admin/logs` با وجود رویداد ورود ۵۰۰ می‌داد:** رابطه `user()` در `App\Models\LoginEvent` تعریف نشده بود؛ اضافه شد + تست رگرسیون در `StorefrontTest`.
5. **هم‌زمانی امتیاز در MySQL:** خواندن موجودی با SELECT معمولی در REPEATABLE READ باعث می‌شد دو redeem هم‌زمان هر دو موفق شوند؛ `balanceForAccount` داخل تراکنش با `lockForUpdate()` اصلاح شد و `ConcurrencyMysqlTest` در CI موفق شد.
6. **rollback کامل SQLite/MySQL:** غیرفعال‌سازی FK در `down()` اسکیمای پایه، حذف ایندکس‌های `is_test`/`reversal_of_id` پیش از drop column و ایندکس اختصاصی `order_id` برای قفل مرجوعی (رفع خطای 1553 MySQL).

## پوشش تست‌های پیشین (خلاصه)

- `RbacTest`، `OrderPrivacyTest`، `SandboxIsolationTest`، `ShippingAndCartTest`، `AdminCrudSecurityTest`، `SecurityHardeningTest`، `MarketingCampaignTest`، `CartCheckoutTest`، `InstallerAndReviewTest`، `AdminActionsTest`، `LoginFlowTest`، `StorefrontTest`.

## چیزهایی که هنوز باید قبل از تولید بررسی شود
1. workflowهای `Tests (MySQL 8 + SQLite)` و `Browser Tests (Playwright)` در GitHub Actions اجرا و موفق شدند.
2. تنظیم واقعی `.env` (APP_KEY، DB، SMTP/SMS در صورت نیاز، HTTPS) و حذف `APP_DEBUG=true`.
3. تعیین Document Root روی `public` یا استفاده از `.htaccess` مطابق `docs/HOSTING_COMPATIBILITY.md`.
4. تست ارسال واقعی پیامک/ایمیل و درگاه پرداخت واقعی همچنان خارج از محدوده این نسخه است.
5. اجرای cron برای `eli:expire` و صف database worker (یا صف sync روی هاست) و محافظت از مسیر `/install` پس از نصب.
