<?php

namespace App\Http\Middleware;

use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStoreOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin*', 'install*', 'media/*', 'up', 'sitemap.xml', 'payment/*', 'livewire/*')) {
            return $next($request);
        }
        if (auth()->check() && auth()->user()->isAdmin()) {
            return $next($request);
        }
        $closed = false;
        $message = null;
        try {
            $settings = app(SettingsService::class);
            $closed = (bool) $settings->get('store_closed', false);
            $message = $settings->get('maintenance_message');
        } catch (\Throwable) {
            // Database not ready (e.g. before installation): do not block.
        }
        if (! $closed) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => $message ?: 'فروشگاه موقتاً در حال به‌روزرسانی است.'], 503);
        }

        return response()->view('store.maintenance', ['message' => $message ?: 'فروشگاه موقتاً در حال به‌روزرسانی است. به‌زودی بازمی‌گردیم.'], 503);
    }
}
