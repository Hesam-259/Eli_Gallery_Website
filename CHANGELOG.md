# تغییرات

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

## [1.0.0] — 2026-12-23
- Initial public release. See `docs/CHANGELOG.md` for earlier details.
