<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\LoginEvent;
use App\Models\User;
use App\Services\Sms\SmsManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AdminAuthController extends Controller
{
    public function showLogin()
    {
        return view('admin.login');
    }

    public function login(Request $request, SmsManager $sms)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->where('is_admin', true)->first();
        $ok = $user && $user->is_active && Hash::check($data['password'], (string) $user->password);

        LoginEvent::create([
            'user_id' => $user?->id, 'identifier' => $data['email'], 'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 250), 'success' => $ok, 'event' => 'admin_login', 'created_at' => now(),
        ]);

        if (! $ok) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'ایمیل یا رمز عبور نادرست است یا حساب غیرفعال شده است.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        AdminAuditLog::create([
            'user_id' => $user->id, 'action' => 'admin.login', 'ip' => $request->ip(), 'created_at' => now(),
        ]);

        // Optional SMS security alert (only when a real provider is configured; never blocks login on failure).
        if ($user->mobile && config('eli.sms.driver') !== 'log') {
            try {
                $sms->driver()->send($user->mobile, 'ورود به پنل مدیریت الی گالری. اگر شما نبودید، رمز عبور را تغییر دهید.');
            } catch (\Throwable) {
            }
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request)
    {
        AdminAuditLog::create(['user_id' => $request->user()?->id, 'action' => 'admin.logout', 'ip' => $request->ip(), 'created_at' => now()]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
