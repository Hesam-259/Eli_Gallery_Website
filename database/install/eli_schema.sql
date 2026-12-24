-- Eli Gallery schema for MySQL 8 / MariaDB 10.4+

-- Generated from migrations. Charset: utf8mb4. All tables ENGINE=InnoDB.

-- Note: the installer runs these migrations automatically; this file is for manual import via phpMyAdmin when preferred.

--

-- IMPORTANT: MySQL/MariaDB DDL statements cause implicit commits. Do NOT wrap this file in a

-- transaction and do not assume a failed import is rolled back. Import into an EMPTY database.

-- If the import fails part-way: delete all tables / recreate an empty database, fix the reported

-- error (usually lack of CREATE privilege or a too-small upload limit), then run the import again.

-- Foreign key checks are disabled during the import so table order is not a problem; they are

-- re-enabled at the end. If import aborts early, re-enable them by reconnecting before dropping tables.


SET NAMES utf8mb4;

SET time_zone = '+03:30';

SET FOREIGN_KEY_CHECKS = 0;

create table `users` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) null, `email` varchar(255) null, `mobile` varchar(20) null, `mobile_verified_at` timestamp null, `email_verified_at` timestamp null, `password` varchar(255) null, `role_id` bigint unsigned null, `is_admin` tinyint(1) not null default '0', `is_active` tinyint(1) not null default '1', `two_factor_secret` text null, `two_factor_confirmed_at` timestamp null, `two_factor_recovery_codes` text null, `remember_token` varchar(100) null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `users` add unique `users_email_unique`(`email`);
alter table `users` add unique `users_mobile_unique`(`mobile`);
alter table `users` add index `users_role_id_index`(`role_id`);
alter table `users` add index `users_is_admin_index`(`is_admin`);
create table `password_reset_tokens` (`email` varchar(255) not null, `token` varchar(255) not null, `created_at` timestamp null, primary key (`email`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
create table `sessions` (`id` varchar(255) not null, `user_id` bigint unsigned null, `ip_address` varchar(45) null, `user_agent` text null, `payload` longtext not null, `last_activity` int not null, primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `sessions` add index `sessions_user_id_index`(`user_id`);
alter table `sessions` add index `sessions_last_activity_index`(`last_activity`);
create table `cache` (`key` varchar(255) not null, `value` mediumtext not null, `expiration` bigint not null, primary key (`key`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `cache` add index `cache_expiration_index`(`expiration`);
create table `cache_locks` (`key` varchar(255) not null, `owner` varchar(255) not null, `expiration` bigint not null, primary key (`key`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `cache_locks` add index `cache_locks_expiration_index`(`expiration`);
create table `jobs` (`id` bigint unsigned not null auto_increment primary key, `queue` varchar(255) not null, `payload` longtext not null, `attempts` smallint unsigned not null, `reserved_at` int unsigned null, `available_at` int unsigned not null, `created_at` int unsigned not null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `jobs` add index `jobs_queue_index`(`queue`);
create table `job_batches` (`id` varchar(255) not null, `name` varchar(255) not null, `total_jobs` int not null, `pending_jobs` int not null, `failed_jobs` int not null, `failed_job_ids` longtext not null, `options` mediumtext null, `cancelled_at` int null, `created_at` int not null, `finished_at` int null, primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
create table `failed_jobs` (`id` bigint unsigned not null auto_increment primary key, `uuid` varchar(255) not null, `connection` varchar(255) not null, `queue` varchar(255) not null, `payload` longtext not null, `exception` longtext not null, `failed_at` timestamp not null default CURRENT_TIMESTAMP) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `failed_jobs` add index `failed_jobs_connection_queue_failed_at_index`(`connection`, `queue`, `failed_at`);
alter table `failed_jobs` add unique `failed_jobs_uuid_unique`(`uuid`);
create table `roles` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `slug` varchar(255) not null, `description` varchar(255) null, `is_system` tinyint(1) not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `roles` add unique `roles_slug_unique`(`slug`);
create table `permissions` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `slug` varchar(255) not null, `group` varchar(255) not null default 'general', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `permissions` add unique `permissions_slug_unique`(`slug`);
create table `permission_role` (`role_id` bigint unsigned not null, `permission_id` bigint unsigned not null, primary key (`role_id`, `permission_id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `permission_role` add constraint `permission_role_role_id_foreign` foreign key (`role_id`) references `roles` (`id`) on delete cascade;
alter table `permission_role` add constraint `permission_role_permission_id_foreign` foreign key (`permission_id`) references `permissions` (`id`) on delete cascade;
create table `customer_profiles` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `first_name` varchar(255) null, `last_name` varchar(255) null, `national_code` varchar(10) null, `birth_date` date null, `gender` varchar(10) null, `referral_code` varchar(20) null, `referred_by` bigint unsigned null, `preferences` json null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `customer_profiles` add constraint `customer_profiles_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `customer_profiles` add constraint `customer_profiles_referred_by_foreign` foreign key (`referred_by`) references `users` (`id`) on delete set null;
alter table `customer_profiles` add unique `customer_profiles_user_id_unique`(`user_id`);
alter table `customer_profiles` add unique `customer_profiles_referral_code_unique`(`referral_code`);
create table `addresses` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `title` varchar(60) not null default 'آدرس من', `receiver_name` varchar(255) not null, `receiver_mobile` varchar(20) not null, `province` varchar(80) not null, `city` varchar(80) not null, `postal_code` varchar(12) null, `address` text not null, `plate` varchar(20) null, `unit` varchar(20) null, `is_default` tinyint(1) not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `addresses` add constraint `addresses_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `addresses` add index `addresses_user_id_is_default_index`(`user_id`, `is_default`);
create table `otp_codes` (`id` bigint unsigned not null auto_increment primary key, `mobile` varchar(20) not null, `purpose` varchar(20) not null default 'login', `code_hash` varchar(255) not null, `attempts` tinyint unsigned not null default '0', `ip` varchar(45) null, `expires_at` timestamp not null, `used_at` timestamp null, `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `otp_codes` add index `otp_codes_mobile_purpose_created_at_index`(`mobile`, `purpose`, `created_at`);
alter table `otp_codes` add index `otp_codes_mobile_index`(`mobile`);
create table `login_events` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned null, `identifier` varchar(190) null, `ip` varchar(45) null, `user_agent` varchar(255) null, `success` tinyint(1) not null default '0', `event` varchar(40) not null default 'login', `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `login_events` add constraint `login_events_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `login_events` add index `login_events_created_at_index`(`created_at`);
create table `categories` (`id` bigint unsigned not null auto_increment primary key, `parent_id` bigint unsigned null, `name` varchar(255) not null, `slug` varchar(255) not null, `description` text null, `image` varchar(255) null, `banner` varchar(255) null, `is_active` tinyint(1) not null default '1', `show_in_menu` tinyint(1) not null default '1', `sort_order` int unsigned not null default '0', `meta_title` varchar(255) null, `meta_description` varchar(500) null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `categories` add constraint `categories_parent_id_foreign` foreign key (`parent_id`) references `categories` (`id`) on delete set null;
alter table `categories` add index `categories_parent_id_sort_order_index`(`parent_id`, `sort_order`);
alter table `categories` add unique `categories_slug_unique`(`slug`);
create table `brands` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `slug` varchar(255) not null, `logo` varchar(255) null, `is_active` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `brands` add unique `brands_slug_unique`(`slug`);
create table `collections` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `slug` varchar(255) not null, `description` text null, `image` varchar(255) null, `is_active` tinyint(1) not null default '1', `is_featured` tinyint(1) not null default '0', `sort_order` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `collections` add unique `collections_slug_unique`(`slug`);
create table `products` (`id` bigint unsigned not null auto_increment primary key, `category_id` bigint unsigned null, `brand_id` bigint unsigned null, `name` varchar(255) not null, `slug` varchar(255) not null, `search_text` text null, `short_description` text null, `description` longtext null, `price` bigint unsigned not null default '0', `previous_price` bigint unsigned null, `gender` varchar(10) not null default 'women', `material` varchar(255) null, `fabric_details` text null, `care_instructions` text null, `size_guide` text null, `video_url` varchar(255) null, `badge` varchar(255) null, `is_active` tinyint(1) not null default '1', `is_featured` tinyint(1) not null default '0', `show_in_new_arrivals` tinyint(1) not null default '0', `show_in_best_sellers` tinyint(1) not null default '0', `meta_title` varchar(255) null, `meta_description` varchar(500) null, `views_count` bigint unsigned not null default '0', `sold_count` bigint unsigned not null default '0', `rating_avg` decimal(3, 2) not null default '0', `rating_count` int unsigned not null default '0', `published_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `products` add constraint `products_category_id_foreign` foreign key (`category_id`) references `categories` (`id`) on delete set null;
alter table `products` add constraint `products_brand_id_foreign` foreign key (`brand_id`) references `brands` (`id`) on delete set null;
alter table `products` add index `products_category_id_is_active_index`(`category_id`, `is_active`);
alter table `products` add index `products_is_active_is_featured_index`(`is_active`, `is_featured`);
alter table `products` add index `products_is_active_price_index`(`is_active`, `price`);
alter table `products` add unique `products_slug_unique`(`slug`);
alter table `products` add index `products_gender_index`(`gender`);
alter table `products` add index `products_is_active_index`(`is_active`);
create table `product_images` (`id` bigint unsigned not null auto_increment primary key, `product_id` bigint unsigned not null, `path` varchar(255) not null, `alt` varchar(255) null, `is_primary` tinyint(1) not null default '0', `sort_order` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `product_images` add constraint `product_images_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
alter table `product_images` add index `product_images_product_id_sort_order_index`(`product_id`, `sort_order`);
create table `product_variants` (`id` bigint unsigned not null auto_increment primary key, `product_id` bigint unsigned not null, `sku` varchar(64) not null, `color` varchar(60) null, `color_hex` varchar(10) null, `size` varchar(30) null, `price_adjustment` bigint not null default '0', `stock_quantity` int not null default '0', `reserved_quantity` int unsigned not null default '0', `barcode` varchar(64) null, `image` varchar(255) null, `is_active` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `product_variants` add constraint `product_variants_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
alter table `product_variants` add index `product_variants_product_id_is_active_index`(`product_id`, `is_active`);
alter table `product_variants` add index `product_variants_product_id_color_size_index`(`product_id`, `color`, `size`);
alter table `product_variants` add unique `product_variants_sku_unique`(`sku`);
create table `attributes` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `slug` varchar(255) not null, `is_filterable` tinyint(1) not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `attributes` add unique `attributes_slug_unique`(`slug`);
create table `attribute_values` (`id` bigint unsigned not null auto_increment primary key, `attribute_id` bigint unsigned not null, `value` varchar(255) not null, `slug` varchar(255) not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `attribute_values` add constraint `attribute_values_attribute_id_foreign` foreign key (`attribute_id`) references `attributes` (`id`) on delete cascade;
alter table `attribute_values` add unique `attribute_values_attribute_id_slug_unique`(`attribute_id`, `slug`);
create table `attribute_value_product` (`attribute_value_id` bigint unsigned not null, `product_id` bigint unsigned not null, primary key (`attribute_value_id`, `product_id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `attribute_value_product` add constraint `attribute_value_product_attribute_value_id_foreign` foreign key (`attribute_value_id`) references `attribute_values` (`id`) on delete cascade;
alter table `attribute_value_product` add constraint `attribute_value_product_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
create table `collection_product` (`collection_id` bigint unsigned not null, `product_id` bigint unsigned not null, primary key (`collection_id`, `product_id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `collection_product` add constraint `collection_product_collection_id_foreign` foreign key (`collection_id`) references `collections` (`id`) on delete cascade;
alter table `collection_product` add constraint `collection_product_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
create table `product_tags` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `slug` varchar(255) not null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `product_tags` add unique `product_tags_slug_unique`(`slug`);
create table `product_product_tag` (`product_id` bigint unsigned not null, `product_tag_id` bigint unsigned not null, primary key (`product_id`, `product_tag_id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `product_product_tag` add constraint `product_product_tag_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
alter table `product_product_tag` add constraint `product_product_tag_product_tag_id_foreign` foreign key (`product_tag_id`) references `product_tags` (`id`) on delete cascade;
create table `reviews` (`id` bigint unsigned not null auto_increment primary key, `product_id` bigint unsigned not null, `user_id` bigint unsigned not null, `rating` tinyint unsigned not null, `title` varchar(150) null, `body` text not null, `status` varchar(20) not null default 'pending', `is_verified_purchase` tinyint(1) not null default '0', `is_reported` tinyint(1) not null default '0', `report_reason` varchar(500) null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `reviews` add constraint `reviews_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
alter table `reviews` add constraint `reviews_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `reviews` add unique `reviews_product_id_user_id_unique`(`product_id`, `user_id`);
alter table `reviews` add index `reviews_status_index`(`status`);
create table `wishlists` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `product_id` bigint unsigned not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `wishlists` add constraint `wishlists_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `wishlists` add constraint `wishlists_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
alter table `wishlists` add unique `wishlists_user_id_product_id_unique`(`user_id`, `product_id`);
create table `recently_viewed` (`id` bigint unsigned not null auto_increment primary key, `session_key` varchar(100) not null, `user_id` bigint unsigned null, `product_id` bigint unsigned not null, `viewed_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `recently_viewed` add constraint `recently_viewed_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `recently_viewed` add constraint `recently_viewed_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
alter table `recently_viewed` add unique `recently_viewed_session_key_product_id_unique`(`session_key`, `product_id`);
alter table `recently_viewed` add index `recently_viewed_session_key_index`(`session_key`);
create table `search_history` (`id` bigint unsigned not null auto_increment primary key, `session_key` varchar(100) not null, `user_id` bigint unsigned null, `term` varchar(255) not null, `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `search_history` add constraint `search_history_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `search_history` add index `search_history_session_key_index`(`session_key`);
create table `carts` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned null, `session_key` varchar(100) null, `status` varchar(20) not null default 'active', `coupon_code` varchar(60) null, `gift_card_code` varchar(40) null, `gift_card_amount` bigint unsigned not null default '0', `last_activity_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `carts` add constraint `carts_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `carts` add index `carts_user_id_status_index`(`user_id`, `status`);
alter table `carts` add index `carts_session_key_index`(`session_key`);
alter table `carts` add index `carts_status_index`(`status`);
alter table `carts` add index `carts_last_activity_at_index`(`last_activity_at`);
create table `cart_items` (`id` bigint unsigned not null auto_increment primary key, `cart_id` bigint unsigned not null, `product_id` bigint unsigned not null, `variant_id` bigint unsigned null, `quantity` int unsigned not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `cart_items` add constraint `cart_items_cart_id_foreign` foreign key (`cart_id`) references `carts` (`id`) on delete cascade;
alter table `cart_items` add constraint `cart_items_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete cascade;
alter table `cart_items` add constraint `cart_items_variant_id_foreign` foreign key (`variant_id`) references `product_variants` (`id`) on delete cascade;
alter table `cart_items` add unique `cart_items_cart_id_product_id_variant_id_unique`(`cart_id`, `product_id`, `variant_id`);
create table `shipping_methods` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `description` varchar(255) null, `type` varchar(20) not null default 'flat', `base_cost` bigint unsigned not null default '0', `per_unit_cost` bigint unsigned not null default '0', `free_shipping_threshold` bigint unsigned null, `min_order_total` bigint unsigned null, `regions` varchar(255) null, `eta_min_days` tinyint unsigned not null default '2', `eta_max_days` tinyint unsigned not null default '5', `is_active` tinyint(1) not null default '1', `sort_order` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
create table `orders` (`id` bigint unsigned not null auto_increment primary key, `order_number` varchar(30) not null, `user_id` bigint unsigned not null, `status` varchar(30) not null default 'awaiting_payment', `payment_status` varchar(20) not null default 'unpaid', `subtotal` bigint unsigned not null default '0', `discount_total` bigint unsigned not null default '0', `shipping_cost` bigint unsigned not null default '0', `loyalty_discount` bigint unsigned not null default '0', `gift_card_amount` bigint unsigned not null default '0', `total` bigint unsigned not null default '0', `coupon_code` varchar(60) null, `loyalty_points_redeemed` int not null default '0', `loyalty_points_earned` int not null default '0', `shipping_method_id` bigint unsigned null, `shipping_method_name` varchar(255) null, `shipping_eta` varchar(255) null, `tracking_code` varchar(100) null, `shipping_note` varchar(500) null, `address_snapshot` json null, `customer_note` varchar(500) null, `admin_note` varchar(500) null, `is_test_transaction` tinyint(1) not null default '0', `paid_at` timestamp null, `shipped_at` timestamp null, `delivered_at` timestamp null, `cancelled_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `orders` add constraint `orders_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete restrict;
alter table `orders` add constraint `orders_shipping_method_id_foreign` foreign key (`shipping_method_id`) references `shipping_methods` (`id`) on delete set null;
alter table `orders` add index `orders_user_id_created_at_index`(`user_id`, `created_at`);
alter table `orders` add index `orders_status_created_at_index`(`status`, `created_at`);
alter table `orders` add index `orders_created_at_is_test_transaction_index`(`created_at`, `is_test_transaction`);
alter table `orders` add unique `orders_order_number_unique`(`order_number`);
alter table `orders` add index `orders_status_index`(`status`);
alter table `orders` add index `orders_is_test_transaction_index`(`is_test_transaction`);
create table `order_items` (`id` bigint unsigned not null auto_increment primary key, `order_id` bigint unsigned not null, `product_id` bigint unsigned null, `variant_id` bigint unsigned null, `product_name` varchar(255) not null, `slug` varchar(255) null, `image` varchar(255) null, `sku` varchar(64) null, `color` varchar(60) null, `size` varchar(30) null, `unit_price` bigint unsigned not null, `quantity` int unsigned not null, `line_total` bigint unsigned not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `order_items` add constraint `order_items_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete cascade;
alter table `order_items` add constraint `order_items_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete set null;
alter table `order_items` add constraint `order_items_variant_id_foreign` foreign key (`variant_id`) references `product_variants` (`id`) on delete set null;
create table `order_events` (`id` bigint unsigned not null auto_increment primary key, `order_id` bigint unsigned not null, `from_status` varchar(30) null, `to_status` varchar(30) not null, `note` varchar(500) null, `actor_type` varchar(20) not null default 'system', `actor_id` bigint unsigned null, `is_customer_visible` tinyint(1) not null default '1', `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `order_events` add constraint `order_events_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete cascade;
alter table `order_events` add index `order_events_order_id_created_at_index`(`order_id`, `created_at`);
create table `stock_reservations` (`id` bigint unsigned not null auto_increment primary key, `order_id` bigint unsigned not null, `variant_id` bigint unsigned not null, `quantity` int unsigned not null, `expires_at` timestamp not null, `released_at` timestamp null, `committed_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `stock_reservations` add constraint `stock_reservations_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete cascade;
alter table `stock_reservations` add constraint `stock_reservations_variant_id_foreign` foreign key (`variant_id`) references `product_variants` (`id`) on delete cascade;
alter table `stock_reservations` add index `stock_reservations_expires_at_index`(`expires_at`);
create table `inventory_movements` (`id` bigint unsigned not null auto_increment primary key, `product_id` bigint unsigned null, `variant_id` bigint unsigned not null, `quantity_before` int not null, `quantity_after` int not null, `delta` int not null, `reason` varchar(60) not null, `order_id` bigint unsigned null, `actor_id` bigint unsigned null, `note` varchar(255) null, `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `inventory_movements` add constraint `inventory_movements_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete set null;
alter table `inventory_movements` add constraint `inventory_movements_variant_id_foreign` foreign key (`variant_id`) references `product_variants` (`id`) on delete cascade;
alter table `inventory_movements` add constraint `inventory_movements_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete set null;
alter table `inventory_movements` add index `inventory_movements_variant_id_created_at_index`(`variant_id`, `created_at`);
alter table `inventory_movements` add index `inventory_movements_created_at_index`(`created_at`);
create table `return_requests` (`id` bigint unsigned not null auto_increment primary key, `order_id` bigint unsigned not null, `user_id` bigint unsigned not null, `reason` text not null, `status` varchar(20) not null default 'pending', `admin_note` varchar(500) null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `return_requests` add constraint `return_requests_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete cascade;
alter table `return_requests` add constraint `return_requests_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `return_requests` add index `return_requests_status_index`(`status`);
create table `payment_attempts` (`id` bigint unsigned not null auto_increment primary key, `order_id` bigint unsigned not null, `gateway` varchar(30) not null default 'fake', `amount` bigint unsigned not null, `status` varchar(20) not null default 'pending', `reference` varchar(64) not null, `idempotency_key` varchar(100) null, `is_test` tinyint(1) not null default '1', `failure_reason` varchar(255) null, `payload` json null, `paid_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `payment_attempts` add constraint `payment_attempts_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete cascade;
alter table `payment_attempts` add index `payment_attempts_order_id_status_index`(`order_id`, `status`);
alter table `payment_attempts` add index `payment_attempts_status_index`(`status`);
alter table `payment_attempts` add unique `payment_attempts_reference_unique`(`reference`);
alter table `payment_attempts` add unique `payment_attempts_idempotency_key_unique`(`idempotency_key`);
create table `coupons` (`id` bigint unsigned not null auto_increment primary key, `code` varchar(60) not null, `description` varchar(255) null, `type` varchar(20) not null default 'percent', `value` bigint unsigned not null, `min_order_total` bigint unsigned not null default '0', `max_discount` bigint unsigned null, `usage_limit` int unsigned null, `per_user_limit` int unsigned not null default '1', `used_count` int unsigned not null default '0', `category_id` bigint unsigned null, `product_id` bigint unsigned null, `is_automatic` tinyint(1) not null default '0', `is_active` tinyint(1) not null default '1', `is_test` tinyint(1) not null default '0', `starts_at` timestamp null, `ends_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `coupons` add constraint `coupons_category_id_foreign` foreign key (`category_id`) references `categories` (`id`) on delete set null;
alter table `coupons` add constraint `coupons_product_id_foreign` foreign key (`product_id`) references `products` (`id`) on delete set null;
alter table `coupons` add index `coupons_is_active_starts_at_ends_at_index`(`is_active`, `starts_at`, `ends_at`);
alter table `coupons` add unique `coupons_code_unique`(`code`);
create table `coupon_usages` (`id` bigint unsigned not null auto_increment primary key, `coupon_id` bigint unsigned not null, `user_id` bigint unsigned not null, `order_id` bigint unsigned null, `amount` bigint unsigned not null, `used_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `coupon_usages` add constraint `coupon_usages_coupon_id_foreign` foreign key (`coupon_id`) references `coupons` (`id`) on delete cascade;
alter table `coupon_usages` add constraint `coupon_usages_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `coupon_usages` add constraint `coupon_usages_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete set null;
alter table `coupon_usages` add index `coupon_usages_coupon_id_user_id_index`(`coupon_id`, `user_id`);
create table `loyalty_tiers` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `slug` varchar(255) not null, `min_points` int unsigned not null default '0', `earning_multiplier` decimal(4, 2) not null default '1', `discount_percent` tinyint unsigned not null default '0', `perks` varchar(255) null, `is_active` tinyint(1) not null default '1', `sort_order` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `loyalty_tiers` add unique `loyalty_tiers_slug_unique`(`slug`);
create table `loyalty_accounts` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `points_balance` int not null default '0', `lifetime_points` int not null default '0', `tier_slug` varchar(30) not null default 'standard', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `loyalty_accounts` add constraint `loyalty_accounts_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `loyalty_accounts` add unique `loyalty_accounts_user_id_unique`(`user_id`);
create table `loyalty_transactions` (`id` bigint unsigned not null auto_increment primary key, `loyalty_account_id` bigint unsigned not null, `points` int not null, `type` varchar(20) not null, `reason` varchar(255) not null, `order_id` bigint unsigned null, `is_test` tinyint(1) not null default '0', `actor_id` bigint unsigned null, `expires_at` timestamp null, `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `loyalty_transactions` add constraint `loyalty_transactions_loyalty_account_id_foreign` foreign key (`loyalty_account_id`) references `loyalty_accounts` (`id`) on delete cascade;
alter table `loyalty_transactions` add constraint `loyalty_transactions_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete set null;
alter table `loyalty_transactions` add index `loyalty_transactions_loyalty_account_id_created_at_index`(`loyalty_account_id`, `created_at`);
alter table `loyalty_transactions` add index `loyalty_transactions_is_test_index`(`is_test`);
create table `referrals` (`id` bigint unsigned not null auto_increment primary key, `referrer_id` bigint unsigned not null, `referee_id` bigint unsigned not null, `code` varchar(20) not null, `status` varchar(20) not null default 'pending', `reward_points` int not null default '0', `completed_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `referrals` add constraint `referrals_referrer_id_foreign` foreign key (`referrer_id`) references `users` (`id`) on delete cascade;
alter table `referrals` add constraint `referrals_referee_id_foreign` foreign key (`referee_id`) references `users` (`id`) on delete cascade;
alter table `referrals` add unique `referrals_referee_id_unique`(`referee_id`);
create table `gift_cards` (`id` bigint unsigned not null auto_increment primary key, `code` varchar(40) not null, `initial_balance` bigint unsigned not null, `balance` bigint unsigned not null, `issued_to_user_id` bigint unsigned null, `recipient_note` varchar(255) null, `is_active` tinyint(1) not null default '1', `is_test` tinyint(1) not null default '0', `expires_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `gift_cards` add constraint `gift_cards_issued_to_user_id_foreign` foreign key (`issued_to_user_id`) references `users` (`id`) on delete set null;
alter table `gift_cards` add unique `gift_cards_code_unique`(`code`);
create table `gift_card_transactions` (`id` bigint unsigned not null auto_increment primary key, `gift_card_id` bigint unsigned not null, `order_id` bigint unsigned null, `user_id` bigint unsigned null, `amount` bigint not null, `type` varchar(20) not null, `reason` varchar(255) null, `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `gift_card_transactions` add constraint `gift_card_transactions_gift_card_id_foreign` foreign key (`gift_card_id`) references `gift_cards` (`id`) on delete cascade;
alter table `gift_card_transactions` add constraint `gift_card_transactions_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete set null;
alter table `gift_card_transactions` add constraint `gift_card_transactions_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
create table `newsletter_subscribers` (`id` bigint unsigned not null auto_increment primary key, `email` varchar(255) not null, `is_active` tinyint(1) not null default '1', `token` varchar(64) null, `subscribed_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `newsletter_subscribers` add unique `newsletter_subscribers_email_unique`(`email`);
create table `campaigns` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `channel` varchar(20) not null default 'sms', `segment` varchar(30) not null default 'all', `subject` varchar(255) null, `body` text not null, `status` varchar(20) not null default 'draft', `recipients_count` int unsigned not null default '0', `sent_count` int unsigned not null default '0', `scheduled_at` timestamp null, `sent_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
create table `support_conversations` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `subject` varchar(190) not null default 'گفتگو با پشتیبانی', `status` varchar(20) not null default 'open', `assigned_to` bigint unsigned null, `last_message_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `support_conversations` add constraint `support_conversations_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `support_conversations` add index `support_conversations_status_index`(`status`);
alter table `support_conversations` add index `support_conversations_last_message_at_index`(`last_message_at`);
create table `support_messages` (`id` bigint unsigned not null auto_increment primary key, `conversation_id` bigint unsigned not null, `sender_type` varchar(20) not null default 'customer', `sender_id` bigint unsigned null, `body` text not null, `attachment_path` varchar(255) null, `attachment_name` varchar(255) null, `attachment_mime` varchar(100) null, `is_read` tinyint(1) not null default '0', `is_internal_note` tinyint(1) not null default '0', `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `support_messages` add constraint `support_messages_conversation_id_foreign` foreign key (`conversation_id`) references `support_conversations` (`id`) on delete cascade;
alter table `support_messages` add index `support_messages_conversation_id_created_at_index`(`conversation_id`, `created_at`);
create table `user_notifications` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `title` varchar(255) not null, `body` text null, `link` varchar(255) null, `channel` varchar(20) not null default 'in_app', `status` varchar(20) not null default 'sent', `read_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `user_notifications` add constraint `user_notifications_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete cascade;
alter table `user_notifications` add index `user_notifications_user_id_read_at_index`(`user_id`, `read_at`);
create table `homepage_sections` (`id` bigint unsigned not null auto_increment primary key, `key` varchar(50) not null, `type` varchar(40) not null, `title` varchar(255) null, `subtitle` varchar(500) null, `is_active` tinyint(1) not null default '1', `sort_order` int unsigned not null default '0', `settings` json null, `starts_at` timestamp null, `ends_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `homepage_sections` add unique `homepage_sections_key_unique`(`key`);
create table `banners` (`id` bigint unsigned not null auto_increment primary key, `title` varchar(255) not null, `subtitle` varchar(300) null, `image` varchar(255) null, `link` varchar(255) null, `button_text` varchar(60) null, `position` varchar(30) not null default 'home_middle', `is_active` tinyint(1) not null default '1', `sort_order` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
create table `pages` (`id` bigint unsigned not null auto_increment primary key, `slug` varchar(255) not null, `title` varchar(255) not null, `body` longtext null, `meta_title` varchar(255) null, `meta_description` varchar(500) null, `is_active` tinyint(1) not null default '1', `show_in_footer` tinyint(1) not null default '0', `sort_order` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `pages` add unique `pages_slug_unique`(`slug`);
create table `post_categories` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(255) not null, `slug` varchar(255) not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `post_categories` add unique `post_categories_slug_unique`(`slug`);
create table `posts` (`id` bigint unsigned not null auto_increment primary key, `post_category_id` bigint unsigned null, `author_id` bigint unsigned null, `title` varchar(255) not null, `slug` varchar(255) not null, `excerpt` varchar(500) null, `body` longtext not null, `featured_image` varchar(255) null, `meta_title` varchar(255) null, `meta_description` varchar(500) null, `status` varchar(20) not null default 'draft', `published_at` timestamp null, `views_count` bigint unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `posts` add constraint `posts_post_category_id_foreign` foreign key (`post_category_id`) references `post_categories` (`id`) on delete set null;
alter table `posts` add constraint `posts_author_id_foreign` foreign key (`author_id`) references `users` (`id`) on delete set null;
alter table `posts` add unique `posts_slug_unique`(`slug`);
alter table `posts` add index `posts_status_index`(`status`);
alter table `posts` add index `posts_published_at_index`(`published_at`);
create table `settings` (`key` varchar(255) not null, `value` text null, `created_at` timestamp null, `updated_at` timestamp null, primary key (`key`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
create table `admin_audit_logs` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned null, `action` varchar(100) not null, `target_type` varchar(100) null, `target_id` bigint unsigned null, `meta` json null, `ip` varchar(45) null, `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `admin_audit_logs` add constraint `admin_audit_logs_user_id_foreign` foreign key (`user_id`) references `users` (`id`) on delete set null;
alter table `admin_audit_logs` add index `admin_audit_logs_created_at_index`(`created_at`);
alter table `coupon_usages` add `is_test` tinyint(1) not null default '0';
alter table `coupon_usages` add index `coupon_usages_is_test_index`(`is_test`);
alter table `gift_card_transactions` add `is_test` tinyint(1) not null default '0';
alter table `gift_card_transactions` add index `gift_card_transactions_is_test_index`(`is_test`);
create table `order_refunds` (`id` bigint unsigned not null auto_increment primary key, `order_id` bigint unsigned not null, `type` varchar(30) not null, `amount` bigint unsigned not null default '0', `status` varchar(20) not null default 'completed', `reason` varchar(500) null, `actor_id` bigint unsigned null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `order_refunds` add constraint `order_refunds_order_id_foreign` foreign key (`order_id`) references `orders` (`id`) on delete cascade;
alter table `order_refunds` add unique `order_refunds_order_id_type_unique`(`order_id`, `type`);
create table `campaign_recipients` (`id` bigint unsigned not null auto_increment primary key, `campaign_id` bigint unsigned not null, `user_id` bigint unsigned null, `recipient_key` varchar(190) not null, `name` varchar(255) null, `mobile` varchar(20) null, `email` varchar(255) null, `unsubscribe_token` varchar(64) null, `channel` varchar(20) not null, `status` varchar(20) not null default 'pending', `error` varchar(255) null, `sent_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `campaign_recipients` add constraint `campaign_recipients_campaign_id_foreign` foreign key (`campaign_id`) references `campaigns` (`id`) on delete cascade;
alter table `campaign_recipients` add unique `campaign_recipients_campaign_id_recipient_key_unique`(`campaign_id`, `recipient_key`);
alter table `campaign_recipients` add index `campaign_recipients_campaign_id_status_index`(`campaign_id`, `status`);
alter table `campaigns` add `failed_count` int unsigned not null default '0';
alter table `campaigns` add `logged_count` int unsigned not null default '0';
alter table `customer_profiles` add `marketing_opt_in` tinyint(1) not null default '0';
alter table `loyalty_transactions` add `idempotency_key` varchar(150) null;
alter table `loyalty_transactions` add unique `loyalty_transactions_idempotency_key_unique`(`idempotency_key`);
alter table `loyalty_transactions` add `reversal_of_id` bigint unsigned null;
alter table `loyalty_transactions` add index `loyalty_transactions_reversal_of_id_index`(`reversal_of_id`);
alter table `return_requests` add `order_status_before` varchar(30) null;
alter table `return_requests` add `active_lock` tinyint(1) null;
alter table `return_requests` add index `return_requests_order_id_index`(`order_id`);
alter table `return_requests` add unique `return_requests_order_id_active_lock_unique`(`order_id`, `active_lock`);
alter table `campaign_recipients` add `attempts` int unsigned not null default '0';
alter table `campaign_recipients` add `claimed_at` timestamp null;
alter table `campaign_recipients` add `claimed_by` varchar(100) null;
alter table `campaigns` add `uncertain_count` int unsigned not null default '0';
create table `loyalty_lots` (`id` bigint unsigned not null auto_increment primary key, `loyalty_account_id` bigint unsigned not null, `source_transaction_id` bigint unsigned not null, `is_test` tinyint(1) not null default '0', `points_original` int unsigned not null default '0', `points_remaining` int unsigned not null default '0', `points_expired` int unsigned not null default '0', `expires_at` timestamp null, `reversed_at` timestamp null, `expired_at` timestamp null, `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `loyalty_lots` add constraint `loyalty_lots_loyalty_account_id_foreign` foreign key (`loyalty_account_id`) references `loyalty_accounts` (`id`) on delete cascade;
alter table `loyalty_lots` add constraint `loyalty_lots_source_transaction_id_foreign` foreign key (`source_transaction_id`) references `loyalty_transactions` (`id`) on delete cascade;
alter table `loyalty_lots` add index `loyalty_lots_account_expiry_index`(`loyalty_account_id`, `is_test`, `expires_at`);
alter table `loyalty_lots` add unique `loyalty_lots_source_transaction_id_unique`(`source_transaction_id`);
alter table `loyalty_lots` add index `loyalty_lots_is_test_index`(`is_test`);
alter table `loyalty_lots` add index `loyalty_lots_expires_at_index`(`expires_at`);
create table `loyalty_allocations` (`id` bigint unsigned not null auto_increment primary key, `loyalty_transaction_id` bigint unsigned not null, `loyalty_lot_id` bigint unsigned not null, `points` int unsigned not null, `created_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
alter table `loyalty_allocations` add constraint `loyalty_allocations_loyalty_transaction_id_foreign` foreign key (`loyalty_transaction_id`) references `loyalty_transactions` (`id`) on delete cascade;
alter table `loyalty_allocations` add constraint `loyalty_allocations_loyalty_lot_id_foreign` foreign key (`loyalty_lot_id`) references `loyalty_lots` (`id`) on delete cascade;
alter table `loyalty_allocations` add unique `loyalty_allocations_txn_lot_unique`(`loyalty_transaction_id`, `loyalty_lot_id`);

-- Mark migrations as already run (so /install can complete the setup after this import)
create table `migrations` (`id` int unsigned not null auto_increment primary key, `migration` varchar(255) not null, `batch` int not null) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
insert into `migrations` (`id`, `migration`, `batch`) values (1, '0001_01_01_000000_create_users_table', 1);
insert into `migrations` (`id`, `migration`, `batch`) values (2, '0001_01_01_000001_create_cache_table', 1);
insert into `migrations` (`id`, `migration`, `batch`) values (3, '0001_01_01_000002_create_jobs_table', 1);
insert into `migrations` (`id`, `migration`, `batch`) values (4, '2026_01_01_000100_create_eli_schema', 1);
insert into `migrations` (`id`, `migration`, `batch`) values (5, '2026_12_24_000200_pre_release_audit_hardening', 1);
insert into `migrations` (`id`, `migration`, `batch`) values (6, '2026_12_25_000300_final_hardening', 1);
insert into `migrations` (`id`, `migration`, `batch`) values (7, '2026_12_26_000400_loyalty_lots_and_debt', 1);

SET FOREIGN_KEY_CHECKS = 1;

-- Tables: 65
--
-- Recovery after a partial import: recreate an empty database, or run the DROP block below
-- (uncomment manually) and import again. The installer will then only seed and create the admin.
-- DROP TABLE IF EXISTS `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `roles`, `permissions`, `permission_role`, `customer_profiles`, `addresses`, `otp_codes`, `login_events`, `categories`, `brands`, `collections`, `products`, `product_images`, `product_variants`, `attributes`, `attribute_values`, `attribute_value_product`, `collection_product`, `product_tags`, `product_product_tag`, `reviews`, `wishlists`, `recently_viewed`, `search_history`, `carts`, `cart_items`, `shipping_methods`, `orders`, `order_items`, `order_events`, `stock_reservations`, `inventory_movements`, `return_requests`, `payment_attempts`, `coupons`, `coupon_usages`, `loyalty_tiers`, `loyalty_accounts`, `loyalty_transactions`, `referrals`, `gift_cards`, `gift_card_transactions`, `newsletter_subscribers`, `campaigns`, `support_conversations`, `support_messages`, `user_notifications`, `homepage_sections`, `banners`, `pages`, `post_categories`, `posts`, `settings`, `admin_audit_logs`, `order_refunds`, `campaign_recipients`, `loyalty_lots`, `loyalty_allocations`;
