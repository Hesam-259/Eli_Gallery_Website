# پایگاه داده

## کلیات

- موتور: MySQL 8 / MariaDB 10.4+، کدگذاری `utf8mb4`، کولیشن `utf8mb4_unicode_ci`، موتور InnoDB.
- migrationها: پنج فایل در `database/migrations/` که ۶۳ جدول می‌سازند (نسخه ۱.۰.۱: `order_refunds` و `campaign_recipients`، ستون‌های `is_test` و `marketing_opt_in`).
- فایل SQL آماده برای phpMyAdmin: `database/install/eli_schema.sql` (از روی همان migrationها تولید شده و همه جدول‌ها `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4` دارند؛ workflow تست MySQL 8 در `.github/workflows/mysql-tests.yml` اضافه شده اما اجرای واقعی آن در محیط توسعه انجام نشده — پیش از استفاده روی سایت اصلی روی پایگاه آزمایشی import کنید). مایگریشن `2026_12_25_000300_final_hardening` ستون‌های idempotency/reversal وفاداری، قفل مرجوعی فعال و فیلدهای claim کمپین را اضافه می‌کند؛ فایل SQL (۶۳ جدول + ۵ migration) بازتولید شده است. DDL در MySQL تراکنشی نیست؛ در صورت خطای midway دیتابیس خالی بسازید و دوباره import کنید یا بلوک `DROP TABLE IF EXISTS` انتهای فایل را اجرا کنید.
- مبالغ به **تومان** و از نوع `bigint` هستند. هیچ مبلغ اعشاری وجود ندارد.

## جدول‌ها به تفکیک حوزه

### کاربران و امنیت
- `users`: مشتری و مدیر در یک جدول؛ `email` و `password` برای مشتری NULL است (ورود فقط با OTP). `mobile` یکتا، `is_admin`, `role_id`, `is_active`, ستون‌های 2FA (فقط ساختار؛ پیاده‌سازی نشده).
- `customer_profiles`, `addresses`
- `otp_codes` (هش کد، انقضا، تلاش، مصرف‌شده), `login_events` (ورود موفق/ناموفق، IP، UA)
- `sessions` (درایور نشست), `cache`, `jobs`, `failed_jobs`

### کاتالوگ
- `categories` (درختی با `parent_id`), `brands`, `collections`, `collection_product`
- `products` (قیمت، `previous_price`، `search_text` نرمال‌شده برای جستجو، امتیاز، بازدید، فروش، فعال، ویژه…)
- `product_images`, `product_variants` (`sku`, رنگ، سایز، `price_adjustment`, `stock_quantity`, `reserved_quantity`, `is_active`)
- `attributes`, `attribute_values`, `attribute_value_product`, `product_tags`, `product_product_tag`

### تعامل مشتری
- `reviews` (وضعیت pending/approved/rejected، خرید تاییدشده، گزارش‌شده؛ یکتا بر اساس محصول+کاربر)
- `wishlists`, `recently_viewed`, `search_history`

### سبد، سفارش، پرداخت
- `carts` (status: active/converted؛ `coupon_code`, `gift_card_code`), `cart_items`
- `shipping_methods`
- `orders` (`order_number` یکتا، وضعیت، `payment_status`, `is_test_transaction`, مبالغ تفکیک‌شده، `address_snapshot` JSON، زمان‌ها)
- `order_items` (اسنپ‌شات نام، تصویر، رنگ، سایز، قیمت واحد و جمع)
- `order_events` (تاریخ تغییر وضعیت، عامل، یادداشت)
- `stock_reservations` (رزرو ۳۰ دقیقه‌ای موجودی), `inventory_movements` (دفتر گردش موجودی)
- `return_requests`
- `payment_attempts` (`gateway=fake`, `is_test`, `reference` یکتا، `idempotency_key` یکتا، وضعیت pending/success/failed/cancelled/expired)

### بازاریابی و وفاداری
- `coupons`, `coupon_usages`
- `loyalty_tiers`, `loyalty_accounts`, `loyalty_transactions` (دفتر تغییرناپذیر؛ `is_test` جدا؛ `expires_at`)
- `referrals`
- `gift_cards`, `gift_card_transactions` (دارای `is_test`)
- `newsletter_subscribers`, `campaigns`

### پشتیبانی و محتوا
- `support_conversations`, `support_messages` (پیوست خصوصی، `is_internal_note`)
- `user_notifications`
- `homepage_sections` (نوع، ترتیب، بازه نمایش، `settings` JSON)
- `banners`, `pages`, `post_categories`, `posts`
- `settings` (key/value با JSON), `admin_audit_logs`

## قواعد داده مهم

1. **موجودی:** موجودی قابل فروش = `stock_quantity - reserved_quantity`. هر تغییر موجودی از طریق `InventoryService` انجام می‌شود و ردیف `inventory_movements` می‌سازد.
2. **رزرو:** با ثبت سفارش، موجودی رزرو می‌شود؛ با پرداخت موفق کسر قطعی (`commitOrder`)؛ با لغو/انقضا آزاد می‌شود.
3. **امتیاز وفاداری:** `loyalty_transactions` فقط افزودنی است. موجودی واقعی = مجموع تراکنش‌های `is_test=false` منهای `redeem`/`expire`. تراکنش‌های آزمایشی هیچ‌گاه قابل استفاده نیستند.
4. **سفارش آزمایشی:** در نسخه ۱.۰.۰ همه سفارش‌ها `is_test_transaction=true` و `payment_status=paid_test` دارند. «درآمد واقعی» در گزارش‌ها فقط سفارش‌های `payment_status=paid` با `is_test_transaction=false` است.
5. **کوپن:** با ثبت سفارش مصرف ثبت می‌شود و با لغو سفارش پرداخت‌نشده آزاد می‌شود.
6. **حذف:** حذف محصول در پنل مدیریت، محصول را حذف می‌کند؛ اقلام سفارش‌های قبلی اسنپ‌شات خود را دارند، اما لینک محصول در سفارش‌های قدیمی از بین می‌رود (برای حذف دائمی محصولی که فروش داشته، بهتر است آن را «غیرفعال/برداشتن» کنید).

## اجرای مستقیم migration

```bash
php artisan migrate --force
php artisan migrate:fresh --seed --force   # فقط توسعه — همه داده‌ها پاک می‌شود
```

`DatabaseSeeder` در محیط production فقط `CoreSeeder` را اجرا می‌کند و داده نمایشی نمی‌سازد.
