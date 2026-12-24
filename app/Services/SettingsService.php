<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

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
        'return_window_days' => 7,
        'low_stock_threshold' => 3,
        'maintenance_message' => 'فروشگاه به‌زودی باز می‌گردد.',
        'seo_description' => 'الی گالری؛ فروشگاه آنلاین پوشاک و استایل زنانه و مردانه با انتخاب‌هایی خاص و باکیفیت.',
        'google_verification' => '',
        'pwa_enabled' => true,
        'store_closed' => false,
    ];

    /**
     * Settings page allowlist (store configuration fields).
     */
    public const STORE_KEYS = [
        'store_name', 'support_phone', 'support_email', 'support_hours', 'store_address',
        'currency_label', 'digit_style', 'low_stock_threshold', 'loyalty_points_per_toman',
        'loyalty_point_value_toman', 'loyalty_min_redeem_points', 'loyalty_points_expiry_days',
        'referral_reward_points', 'referral_referee_points', 'review_edit_days', 'return_window_days',
        'maintenance_message', 'google_verification', 'loyalty_enabled', 'store_closed',
    ];

    /**
     * Appearance page allowlist (branding, colors and theme fields).
     */
    public const APPEARANCE_KEYS = [
        'logo_text', 'logo_english', 'store_tagline', 'theme_default',
        'color_light_primary', 'color_light_accent', 'color_light_bg',
        'color_dark_primary', 'color_dark_bg', 'color_signature_primary', 'color_signature_bg',
        'announcement_text', 'announcement_active', 'instagram', 'telegram', 'whatsapp',
        'pinterest', 'seo_description',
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

    public function isAllowedKey(string $key): bool
    {
        return array_key_exists($key, self::DEFAULTS);
    }

    public function set(string $key, mixed $value): void
    {
        if (! $this->isAllowedKey($key)) {
            throw new InvalidArgumentException('Setting key is not allowlisted: '.$key);
        }
        Setting::updateOrCreate(['key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]);
        $this->cache = null;
    }

    /**
     * Persist only allowlisted configuration keys. Unknown keys are ignored so
     * arbitrary Livewire state can never create unrelated settings rows.
     */
    public function setMany(array $values): void
    {
        $filtered = array_intersect_key($values, self::DEFAULTS);
        if ($filtered === []) {
            return;
        }
        DB::transaction(function () use ($filtered) {
            foreach ($filtered as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]);
            }
        });
        $this->cache = null;
    }

    public function flush(): void
    {
        $this->cache = null;
    }
}
