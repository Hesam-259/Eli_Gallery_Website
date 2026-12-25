<?php

return [
    'brand' => [
        'name_fa' => 'الی گالری',
        'name_en' => 'Eli Gallery',
        'tagline' => 'پوشاک و استایل، با دقت انتخاب شده',
    ],

    'currency' => [
        'name' => 'تومان',
        'symbol' => 'تومان',
        // Some Iranian providers expect Rial amounts. 1 Toman = 10 Rial.
        'rial_multiplier' => 10,
    ],

    'install_key' => env('INSTALL_KEY'),

    'otp' => [
        'length' => 6,
        'ttl_seconds' => 120,
        'resend_cooldown' => 60,
        'max_attempts' => 5,
        'max_per_ip_per_hour' => 20,
        'max_per_mobile_per_hour' => 5,
        // Accepted as a fixed code only outside production; must be empty in production.
        'test_code' => env('APP_ENV') === 'production' ? null : env('OTP_TEST_CODE'),
    ],

    'sms' => [
        // Drivers: log, array, kavenegar, farazsms
        'driver' => env('SMS_DRIVER', 'log'),
        'kavenegar' => [
            'api_key' => env('KAVENEGAR_API_KEY'),
            'sender' => env('KAVENEGAR_SENDER'),
            'otp_template' => env('KAVENEGAR_OTP_TEMPLATE', 'verify'),
        ],
        'farazsms' => [
            'api_key' => env('FARAZSMS_API_KEY'),
            'sender' => env('FARAZSMS_SENDER'),
            // Pattern UID from the FarazSMS panel (required for OTP).
            'otp_pattern' => env('FARAZSMS_OTP_PATTERN_CODE'),
            // Variable name used inside that pattern, e.g. "code" in %code%.
            'otp_pattern_var' => env('FARAZSMS_OTP_PATTERN_VAR', 'code'),
        ],
    ],

    'payment' => [
        // Real payment providers are not enabled in this release.
        'test_mode' => (bool) env('PAYMENT_TEST_MODE', true),
        'driver' => env('PAYMENT_DRIVER', 'fake'),
    ],

    'uploads' => [
        'max_kb' => 4096,
        'image_quality' => 82,
        'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'attachment_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
    ],

    'security' => [
        'admin_session_minutes' => (int) env('ADMIN_SESSION_MINUTES', 120),
        // Set to true to deliver the CSP in Report-Only mode while tuning in real browsers.
        'csp_report_only' => (bool) env('CSP_REPORT_ONLY', false),
    ],
];
