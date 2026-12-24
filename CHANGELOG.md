# تاریخچه تغییرات

## v1.0.2

- دفتر امتیاز تغییرناپذیر با source lot، allocation و بدهی داخلی؛ برگشت کامل امتیاز مصرف‌شده و بازپرداخت بدهی با درآمدهای بعدی.
- انقضا فقط روی مانده lotهای منقضی؛ جلوگیری از انقضای مضاعف و رقابت هم‌زمان با برگشت.
- نهایی‌شدن امن کمپین با قفل ردیف و بررسی مجدد recipientهای فعال؛ جلوگیری از نهایی‌سازی زودهنگام و ارسال تکراری.
- خطای دقیق مرجوعی تکراری و log خطاهای دیگر؛ اعتبارسنجی کامل وضعیت/پرداخت سفارش در تایید و تکمیل مرجوعی.
- سیاست سخت‌گیرانه self-hosted برای تصاویر CMS، `media_url` و `HtmlSanitizer` + دستور `eli:audit-remote-media` + گارد CDN در CI.
- PWA `eli-v2` با حذف کش قدیمی، عدم کش مسیرهای خصوصی و مستندسازی شفاف آفلاین/ایران.
- تست‌های جدید PHPUnit و Playwright، upgrade از v1.0.1 و بسته v1.0.2.

# تغییرات

## [1.0.3] — 2026-12-24
### Removed
- Complete Loyalty/Points/Referral subsystem: classes, Livewire actions, routes, views, settings, seeders, tests and docs active references.
- Forward-only migration `2026_12_27_000500_remove_loyalty` drops `loyalty_allocations`, `loyalty_lots`, `loyalty_transactions`, `loyalty_accounts`, `referrals`, `loyalty_tiers`, order loyalty columns, profile referral columns and loyalty/referral settings. Historical order total/items/payments are untouched. `down()` recreates schema only (data recovery requires backup).
- Read-only preflight: `php artisan eli:loyalty-removal-preflight {--json}`.

### Hardened
- Shared-host campaign queue: real database queue job, `eli:queue-work` with `flock`, scheduled `eli:campaign-recover`, chunk=10, timeout=120, backoff=60, retry_after=180, queued-job deduplication, stale lease → `uncertain` (never auto-resent), immutable final campaign states.
- OTP: transaction + row lock verify, per-mobile+purpose lock for request (MySQL `GET_LOCK`, cache lock fallback), rate limits/cooldown/max attempts, controlled production disabled log/array SMS error, no OTP body logging.
- SMS providers return three-state `SmsResult` (`accepted`, `rejected`, `uncertain`) based on HTTP status, JSON payload, timeout and connection errors; no blind retries on uncertain.
- Returns: read-only `eli:returns-audit`; tests for legacy mismatch, concurrency, idempotent completion and refund.
- Version/config corrected to v1.0.3, SQL schema regenerated (59 application tables + migrations = 60), CI upgrade test from v1.0.2 with legacy loyalty/referral/inconsistent data, CI quality job (composer validate/audit, npm audit, Pint, CDN scan), MySQL concurrency tests for OTP/return/queue.


## [1.0.1] — 2026-12-24

### Security
- Server-side permission guard (`AuthorizesAdmin`) on all mutating Livewire admin actions.
- Removed `viewOrder()` mutation that turned internal order events customer-visible; added guarded internal-note action.
- HTML allowlist sanitizer for CMS/product rich text; nonced CSP header compatible with Livewire/Alpine; admin idle timeout middleware; fail-closed installer lock; private support attachment download route with ownership/permission checks; CSV formula injection neutralization; settings allowlist.
- Campaign consent, recipient tracking via database queue job, honest delivery statuses (sent/accepted/logged/failed) and token-based newsletter unsubscribe.

### Fixed
- Admin CRUD validation for products/variants, categories/brands/collections, coupons/gift cards/tiers, content/banners/pages/posts, settings/appearance.
- Test transaction sandbox isolation for inventory, sold counts, coupon quota, gift cards, loyalty points and referrals.
- Idempotent payment simulation, cancellation, refunds (`order_refunds` unique key) and returns; real-order restock on return.
- Server-side shipping revalidation inside the order transaction and checkout step validation.
- Cart handling of inactive/missing variants, negative final price, stock and guest-cart merge warnings.
- Persian/Arabic digit normalization in catalog price filter; valid collection link; branded favicon; product JSON-LD price in IRR Rial.
- MySQL schema generator now emits `ENGINE=InnoDB` and documents DDL partial-import recovery; added GitHub Actions MySQL test workflow.

### Final hardening (v1.0.1)
- Immutable loyalty ledger with unique `idempotency_key`, compensating `reversal` rows linked by `reversal_of_id`, ledger-based balance/lifetime/tier, idempotent expiry and one-time referral reversal.
- Return workflow: delivered-only window (`return_window_days`), single active return lock, rejection restores prior status, completion requires approval, rejected requests can be resubmitted.
- Campaign worker atomic claim/lease, `uncertain` stale claims (never auto-resent), transient retry, permanent `failed`, `partial` status and `uncertain_count`.
- Reports use one shared data source with real/test separation in dashboard and CSV.
- Installer exit-code checks, non-blocking lock mutex, atomic lock write + verify, safe cleanup.
- Security fixes: internal support notes hidden from customer attachment/read paths; verified purchase ignores test orders; missing `LoginEvent::user()` relation fixed.
- Frontend fixes from browser tests: storefront layout escaping (`HtmlString`), mobile header overflow at 360px, RTL mobile drawer overlay at 768px.
- Added Playwright E2E suite + workflow (8 tests, 5 viewports, themes, customer/admin flows, CSP/console/network checks) and expanded MySQL workflow; Pint clean; composer lock synchronized without dependency upgrades.

## [1.0.0] — 2026-12-23
- Initial public release. See `docs/CHANGELOG.md` for earlier details.
