<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->guest(route('admin.login'));
        }
        if (! $user->isAdmin() || ! $user->is_active) {
            abort(403, 'دسترسی به پنل مدیریت مجاز نیست.');
        }
        if (! $user->role) {
            abort(403, 'برای این حساب مدیر، نقش تعریف نشده است.');
        }

        return $next($request);
    }
}
