<?php

use App\Services\SettingsService;
use App\Support\Jalali;
use App\Support\Persian;

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingsService::class)->get($key, $default);
    }
}

if (! function_exists('media_url')) {
    /**
     * Build a URL for a media path. Uploaded files are served through a
     * controlled route (no public symlink needed). Bundled demo assets live in public/images.
     */
    function media_url(?string $path): string
    {
        if (! $path) {
            return asset('images/placeholder.svg');
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        $path = ltrim($path, '/');
        if (str_starts_with($path, 'images/')) {
            return asset($path);
        }

        return route('media.show', ['path' => $path]);
    }
}

if (! function_exists('toman')) {
    function toman(int|float|string|null $amount): string
    {
        return Persian::price($amount);
    }
}

if (! function_exists('jalali')) {
    function jalali(?DateTimeInterface $date, bool $withTime = false): string
    {
        return Jalali::format($date, $withTime);
    }
}
