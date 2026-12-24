# ساختار پایگاه داده (v1.0.3)

## خلاصه

- پایگاه داده: MySQL 8 (تست‌شده) / MariaDB 10.4+ (ادعای تست نشده) با `utf8mb4_unicode_ci`.
- تعداد واقعی جدول‌های کاربردی: **۵۹** جدول؛ به‌همراه جدول متادیتای `migrations` مجموع **۶۰** جدول در `database/install/eli_schema.sql`.
- اسکیمای کامل MySQL در `database/install/eli_schema.sql` از روی migrationها تولید می‌شود (`php scripts/gen_mysql_schema.php`) و در CI import و بررسی می‌شود.
- همه Migrationهای نسخه‌های قبل دست‌نخورده باقی مانده‌اند؛ حذف Loyalty با Migration جدید `2026_12_27_000500_remove_loyalty.php` انجام می‌شود.

## جدول‌های اصلی

- **فروشگاه:** `categories`, `brands`, `collections`, `products`, `product_images`, `product_variants`, `attributes`, `attribute_values`, `attribute_value_product`, `collection_product`, `product_tags`, `product_product_tag`, `reviews`, `wishlists`, `recently_viewed`, `search_history`
- **سبد و سفارش:** `carts`, `cart_items`, `shipping_methods`, `orders`, `order_items`, `order_events`, `stock_reservations`, `inventory_movements`, `return_requests`, `payment_attempts`, `order_refunds`, `coupons`, `coupon_usages`, `gift_cards`, `gift_card_transactions`
- **مشتری و احراز هویت:** `users`, `customer_profiles`, `addresses`, `otp_codes`, `login_events`, `user_notifications`, `support_conversations`, `support_messages`, `password_reset_tokens`, `sessions`
- **بازاریابی و محتوا:** `newsletter_subscribers`, `campaigns`, `campaign_recipients`, `homepage_sections`, `banners`, `pages`, `post_categories`, `posts`, `settings`, `admin_audit_logs`
- **مدیریت و زیرساخت:** `roles`, `permissions`, `permission_role`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`

## حذف Loyalty در v1.0.3

Migration `2026_12_27_000500_remove_loyalty.php` این ساختارها را حذف می‌کند:

- جدول‌ها (به ترتیب فرزند به والد): `loyalty_allocations`, `loyalty_lots`, `loyalty_transactions`, `loyalty_accounts`, `referrals`, `loyalty_tiers`
- ستون‌های `orders`: `loyalty_discount`, `loyalty_points_redeemed`, `loyalty_points_earned`
- ستون‌های `customer_profiles`: `referral_code`, `referred_by` (به‌همراه Unique Index و Foreign Key مربوط)
- کلیدهای `settings` با پیشوند `loyalty_` و `referral_`

**قواعد داده:**

1. مبالغ تاریخی سفارش‌ها (`subtotal`, `discount_total`, `shipping_cost`, `gift_card_amount`, `total`)، اقلام، پرداخت‌ها و رویدادها هرگز بازمحاسبه یا تغییر داده نمی‌شوند.
2. حذف Loyalty هیچ تأثیری بر `reviews.rating`، نظرات محصول، کوپن، کارت هدیه، انبار یا مرجوعی ندارد.
3. `down()` فقط ساختار خالی v1.0.2 را برای تست rollback می‌سازد؛ داده‌های Loyalty حذف‌شده قابل بازیابی نیستند مگر از Backup واقعی.
4. فرآیند Upgrade و Preflight در `docs/INSTALLATION.md` و `docs/DATABASE` مستند شده است؛ قبل از ارتقا Backup الزامی است.

## قواعد مهم

- **Test Sandbox:** سفارش‌های آزمایشی (`is_test_transaction=true`) هرگز موجودی واقعی، `sold_count`، سهمیه کوپن یا مانده کارت هدیه واقعی را مصرف نمی‌کنند و در گزارش‌های واقعی شمرده نمی‌شوند.
- **سفارش و پرداخت:** مبالغ به تومان (Integer) ذخیره می‌شوند. فرمول سفارش جدید: `Total = Subtotal - CouponDiscount + ShippingCost - GiftCardAmount`.
- **Idempotency:** پرداخت آزمایشی، لغو سفارش، Refund، مرجوعی و Claim گیرنده کمپین با قفل ردیف و قیود یکتا محافظت می‌شوند.
- **صف کمپین:** `campaign_recipients` وضعیت‌های `pending`, `processing`, `sent`, `accepted`, `logged`, `failed`, `uncertain` را با `attempts`, `claimed_at`, `claimed_by` نگه می‌دارد؛ `campaigns.uncertain_count` جداگانه ثبت می‌شود.
- **OTP:** جدول `otp_codes` فقط هش کد را ذخیره می‌کند؛ کد خام هرگز در لاگ یا دیتابیس ذخیره نمی‌شود.
