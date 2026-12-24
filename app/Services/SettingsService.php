<?php

namespace App\Services;

use App\Models\Setting;

class SettingsService
{
    private ?array $cache = null;

    public const DEFAULTS = [
        'store_name' => 'الی گالری',
        'store_tagline' => 'پوشاک و استایل، با دقت انتخاب شده',
        'currency_label' => 'تومان',
        'digit_style' => 'fa',
        'theme_default' => 'light',
        'theme_allow_switch' => true,
        'announcement_text' => 'ارسال رایگان برای سفارش‌های بالای ۳٬۰۰۰٬۰۰۰ تومان',
        'announcement_active' => true,
        'support_phone' => '021-00000000',
        'support_email' => 'hello@eligallery.ir',
        'support_hours' => 'شنبه تا چهارشنبه، ۱۰ تا ۱۸',
        'store_address' => 'تهران، خیابان ولیعصر',
        'instagram' => 'https://instagram.com/eligallery',
        'telegram' => '',
        'whatsapp' => '',
        'pinterest' => '',
        'logo_text' => 'الی گالری',
        'logo_english' => 'ELI GALLERY',
        'color_light_primary' => '#7A2E3B',
        'color_light_accent' => '#B98B5E',
        'color_light_bg' => '#FAF6F0',
        'color_dark_primary' => '#D9A5A5',
        'color_dark_bg' => '#14110F',
        'color_signature_primary' => '#E3B7A0',
        'color_signature_bg' => '#2B161B',
        'loyalty_enabled' => true,
        'loyalty_points_per_toman' => 100000, // 1 point per X Toman
        'loyalty_point_value_toman' => 500,   // value of 1 point on redemption
        'loyalty_min_redeem_points' => 100,
        'loyalty_points_expiry_days' => 365,
        'loyalty_birthday_bonus' => 200,
        'referral_reward_points' => 150,
        'referral_referee_points' => 50,
        'review_edit_days' => 7,
        'low_stock_threshold' => 3,
        'maintenance_message' => 'فروشگاه به‌زودی باز می‌گردد.',
        'seo_description' => 'الی گالری؛ فروشگاه آنلاین پوشاک و استایل زنانه و مردانه با انتخاب‌هایی خاص و باکیفیت.',
        'google_verification' => '',
        'pwa_enabled' => true,
    ];

    public function all(): array
    {
        if ($this->cache === null) {
            $stored = [];
            try {
                $stored = Setting::query()->pluck('value', 'key')->all();
                foreach ($stored as $key => $value) {
                    $decoded = json_decode((string) $value, true);
                    $stored[$key] = json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
                }
            } catch (\Throwable) {
                $stored = [];
            }
            $this->cache = array_merge(self::DEFAULTS, $stored);
        }

        return $this->cache;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        if (array_key_exists($key, $all) && $all[$key] !== null) {
            return $all[$key];
        }

        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public function set(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]);
        $this->cache = null;
    }

    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]);
        }
        $this->cache = null;
    }

    public function flush(): void
    {
        $this->cache = null;
    }
}
