<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces account activity and the administrator idle timeout on every
 * authenticated request. Disabled administrator accounts are logged out and
 * administrator sessions expire after config('eli.security.admin_session_minutes').
 */
class EnforceSessionSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active) {
            $wasAdmin = $user->isAdmin();
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $target = $wasAdmin ? route('admin.login') : route('login');

            return redirect()->to($target)->withErrors(['account' => 'حساب کاربری شما غیرفعال شده است.']);
        }

        if ($user->isAdmin()) {
            $minutes = (int) config('eli.security.admin_session_minutes', 120);
            $last = (int) $request->session()->get('admin_last_activity', 0);
            if ($minutes > 0 && $last > 0 && (time() - $last) > ($minutes * 60)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('admin.login')->withErrors(['email' => 'نشست مدیریت به دلیل عدم فعالیت منقضی شد. لطفا دوباره وارد شوید.']);
            }
            $request->session()->put('admin_last_activity', time());
        }

        return $next($request);
    }
}
