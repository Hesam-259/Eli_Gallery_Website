<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if (! $user || ! $user->isAdmin() || ! $user->is_active || ! $user->hasPermission($permission)) {
            abort(403, 'شما مجوز دسترسی به این بخش را ندارید.');
        }

        return $next($request);
    }
}
