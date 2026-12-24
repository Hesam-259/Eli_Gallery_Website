# گزارش نهایی QA و امنیت — Eli Gallery v1.0.3

**Base Commit:** `599c68201fcfed5176f649cfa96e4ff1b020a635` (v1.0.2)
**شاخه:** `refactor/v1.0.3-remove-loyalty-and-hardening`
**هدف:** حذف کامل Loyalty/Referral، استحکام صف کمپین در هاست اشتراکی، رفع Race Condition OTP، طبقه‌بندی سه‌حالته SMS، Audit مرجوعی‌های قدیمی، تست و انتشار v1.0.3.

## خلاصه تغییرات

- حذف کامل کلاس‌ها، سرویس‌ها، Modelها، Routeها، Viewها، Livewire property/actionها، Seederها، تست‌های وابسته و مستندات فعال Loyalty/Referral؛ حذف جدول‌های `loyalty_allocations`, `loyalty_lots`, `loyalty_transactions`, `loyalty_accounts`, `referrals`, `loyalty_tiers`؛ ستون‌های `orders.loyalty_discount`, `orders.loyalty_points_redeemed`, `orders.loyalty_points_earned`, `customer_profiles.referral_code`, `customer_profiles.referred_by`؛ Index/FK و Settingهای `loyalty_*`/`referral_*` با Migration جدید `2026_12_27_000500_remove_loyalty.php`.
- حفظ کامل Rating/Review محصولات، کوپن، کارت هدیه، سفارش/پرداخت آزمایشی، انبار، مرجوعی، پشتیبانی، RBAC و مبالغ تاریخی.
- افزودن `eli:loyalty-removal-preflight`, `eli:campaign-recover`, `eli:queue-work` (flock), `eli:returns-audit`؛ پیکربندی `QUEUE_CONNECTION=database`, `retry_after=180`, `timeout=120`, `backoff=60`, Batch=10، Scheduler هر دقیقه.
- OTP اتمیک (تراکنش + `lockForUpdate` + `GET_LOCK` MySQL/Cache Lock)، `SmsResult` سه‌حالته و Providerهای واقعی با Http::fake تست شدند.
- اسکیمای SQL: ۵۹ جدول کاربردی (+ `migrations` = ۶۰)؛ فایل `database/install/eli_schema.sql` بازتولید شد.

## نتیجه بررسی‌های محلی (این محیط)

| بررسی | نتیجه |
|---|---|
| PHPUnit (SQLite `:memory:`) | **۱۴۴ موفق، ۶ skipped (فقط تست‌های هم‌زمانی MySQL)، ۱۰۲۳ assertion، ۰ خطا** — ۲۶.۳۳ ثانیه |
| Playwright (Chromium، ۵ Viewport، ۳ Theme، بلاک درخواست‌های غیرهم‌مبدأ) | **۱۱ تست موفق** — ۴.۷ دقیقه |
| Pint | **PASS — ۱۹۲ فایل** |
| Composer validate / audit | معتبر (`composer.json is valid`) / بدون آسیب‌پذیری |
| npm audit / build | `found 0 vulnerabilities` / build موفق |
| CDN Asset Guard | **۰ منبع خارجی در ۶۲ فایل تولیدی** |

## CI و GitHub

- **Base Commit:** `599c68201fcfed5176f649cfa96e4ff1b020a635`
- **Branch:** `refactor/v1.0.3-remove-loyalty-and-hardening`
- **PR:** https://github.com/Hesam-259/Eli_Gallery_Website/pull/3 (Merged)
- **Merge Commit / Main SHA:** `41bd5658b446985bd9b097b2c25c76a172211345`
- **Workflow Tests (MySQL 8 + SQLite):** https://github.com/Hesam-259/Eli_Gallery_Website/actions/runs/51627409816 — **SUCCESS** (همه Jobها: quality، MySQL 8 full + upgrade + SQL import + concurrency، SQLite full)
- **Workflow Browser Tests (Playwright):** https://github.com/Hesam-259/Eli_Gallery_Website/actions/runs/51627409906 — **SUCCESS**
- اجرای مجدد CI روی Merge Commit در main نیز موفق بود: https://github.com/Hesam-259/Eli_Gallery_Website/actions/runs/51628779559 و https://github.com/Hesam-259/Eli_Gallery_Website/actions/runs/51628779487
- **Tag/Release:** ابزار GitHub در این محیط فقط Push/Pull/PR را پشتیبانی می‌کند و امکان ساخت Tag یا GitHub Release وجود ندارد؛ این دو عملیات انجام نشده و باید دستی ساخته شوند (دستورات در انتهای گزارش).

## بسته انتشار و تست نصب/ارتقا

- ZIP با ساختار `eli-gallery/` شامل `vendor/`، `public/build/`، `.env.example`، `database/install/eli_schema.sql` و Migration جدید؛ بدون `.env`، `node_modules`، `dist`، SQLite، لاگ، کش/سشن/ویو کامپایل‌شده و آرتیفکت تست.
- **تست نصب تازه از ZIP:** Extract، `migrate:fresh --seed` روی SQLite موفق؛ ۶۰ جدول، ۰ مسیر Loyalty، ۰ Setting وفاداری؛ HTTP 200 برای `/`, `/products`, `/cart`, `/admin/login`, `/login`.
- **تست ارتقا از ZIP v1.0.2:** دیتابیس v1.0.2 با ۶۶ جدول (شامل Loyalty/Referral) ساخته و Seed شد؛ Preflight اجرا شد؛ Migration `2026_12_27_000500_remove_loyalty` در ۱۶۴ms موفق؛ ۶۰ جدول باقی ماند؛ کاربران ۲→۲، محصولات ۱۲→۱۲، نظرات ۵→۵، کوپن ۲→۲، کارت هدیه ۱→۱؛ جدول/ستون/Setting وفاداری = ۰؛ `eli:returns-audit` خروجی `{"inconsistent":[],"checked":0}`؛ HTTP صفحات اصلی/محصولات/سبد/ورود مدیر/ورود = ۲۰۰.
- SHA-256 و حجم دقیق در فایل `dist/eli-gallery-v1.0.3.zip.sha256` و گزارش نهایی انتشار ثبت شده است.

## محدودیت‌های صریح (تست‌نشده)

- هاست اشتراکی واقعی (DirectAdmin/SpaceIran) و Cron واقعی روی آن تست نشده است.
- دسترس‌پذیری از شبکه ایران/قطع اینترنت تست نشده است.
- Firefox و Safari تست نشده‌اند (Playwright فقط Chromium).
- MariaDB 10.4+ به‌صورت واقعی تست نشده است (CI فقط MySQL 8).
- پرداخت واقعی و پیامک واقعی فعال/تست نشده‌اند؛ هیچ درخواست واقعی به Kavenegar/FarazSMS ارسال نشد (فقط `Http::fake`).
- Tag و GitHub Release فقط در صورت پشتیبانی ابزار قابل ساخت هستند؛ در صورت نبود ابزار باید دستی ساخته شوند.

## Tag و Release دستی (در صورت نبود ابزار GitHub)

```bash
git tag -a v1.0.3 -m "Eli Gallery v1.0.3"
git push origin v1.0.3
gh release create v1.0.3 dist/eli-gallery-v1.0.3.zip dist/eli-gallery-v1.0.3.zip.sha256 --title "Eli Gallery v1.0.3" --notes-file RELEASE_NOTES_v1.0.3.md
```
