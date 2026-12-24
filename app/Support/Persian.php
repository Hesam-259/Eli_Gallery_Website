<?php

namespace App\Support;

class Persian
{
    private const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    private const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    private const LATIN_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /**
     * Normalize Persian/Arabic text for search and comparisons.
     */
    public static function normalize(?string $text): string
    {
        $text = (string) $text;
        $text = str_replace(self::ARABIC_DIGITS, self::LATIN_DIGITS, $text);
        $text = str_replace(self::PERSIAN_DIGITS, self::LATIN_DIGITS, $text);
        $text = str_replace(
            ['ي', 'ى', 'ئ', 'ك', 'ة', 'أ', 'إ', 'آ', 'ؤ', "\u{200C}", "\u{200D}", "\u{FEFF}", 'ـ'],
            ['ی', 'ی', 'ی', 'ک', 'ه', 'ا', 'ا', 'ا', 'و', ' ', ' ', '', '', ''],
            $text
        );
        // Remove diacritics (harakat)
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $text) ?? $text;
        // Lowercase Latin and collapse whitespace
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Convert Latin digits to Persian digits.
     */
    public static function digits(string|int|float|null $value, string $style = 'fa'): string
    {
        $value = (string) $value;
        $target = $style === 'fa' ? self::PERSIAN_DIGITS : self::LATIN_DIGITS;

        return str_replace(($style === 'fa' ? self::LATIN_DIGITS : self::PERSIAN_DIGITS), $target, $value);
    }

    public static function toLatinDigits(string $value): string
    {
        $value = str_replace(self::PERSIAN_DIGITS, self::LATIN_DIGITS, $value);
        $value = str_replace(self::ARABIC_DIGITS, self::LATIN_DIGITS, $value);

        return str_replace(['٬', ',', ' '], '', $value);
    }

    public static function number(int|float|string|null $value): string
    {
        $formatted = number_format((float) $value, 0, '.', ',');
        $style = function_exists('setting') ? setting('digit_style', 'fa') : 'fa';

        return self::digits($formatted, $style === 'en' ? 'en' : 'fa');
    }

    /**
     * Format an integer Toman amount.
     */
    public static function price(int|float|string|null $toman): string
    {
        $unit = function_exists('setting') ? setting('currency_label', 'تومان') : 'تومان';

        return self::number($toman).' '.$unit;
    }

    /**
     * Normalize Iranian mobile numbers to 09xxxxxxxxx.
     */
    public static function mobile(?string $mobile): ?string
    {
        $digits = self::toLatinDigits((string) $mobile);
        $digits = preg_replace('/\D+/', '', $digits) ?? '';
        if (str_starts_with($digits, '0098')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $digits = '0'.$digits;
        }

        return preg_match('/^09\d{9}$/', $digits) ? $digits : null;
    }

    public static function isValidMobile(?string $mobile): bool
    {
        return self::mobile($mobile) !== null;
    }

    public static function maskMobile(?string $mobile): string
    {
        $mobile = (string) $mobile;

        return strlen($mobile) >= 7 ? substr($mobile, 0, 4).'***'.substr($mobile, -3) : $mobile;
    }
}
