<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Order;
use App\Models\RecentlyViewed;
use App\Models\ReturnRequest;
use App\Models\UserNotification;
use App\Services\CartService;
use App\Services\LoyaltyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function dashboard(Request $request, LoyaltyService $loyalty)
    {
        $user = $request->user();
        $user->load('profile', 'loyaltyAccount');
        $orders = $user->orders()->latest()->limit(5)->get();
        $stats = [
            'orders' => $user->orders()->count(),
            'active' => $user->orders()->whereNotIn('status', ['delivered', 'cancelled', 'refunded'])->count(),
            'points' => $loyalty->realBalance($user),
            'wishlist' => $user->wishlist()->count(),
        ];
        $account = $loyalty->accountFor($user);
        $tier = $loyalty->tierFor($account);
        $unread = UserNotification::where('user_id', $user->id)->whereNull('read_at')->count();
        $recent = RecentlyViewed::where('session_key', session()->getId())->with('product.images')->latest('viewed_at')->limit(4)->get()->pluck('product')->filter();

        return view('store.account.dashboard', compact('user', 'orders', 'stats', 'account', 'tier', 'unread', 'recent'));
    }

    public function orders(Request $request)
    {
        $orders = $request->user()->orders()->latest()->paginate(10);
        $status = $request->string('status')->toString();

        return view('store.account.orders', compact('orders', 'status'));
    }

    public function orderShow(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        $order->load(['items', 'events' => fn ($q) => $q->where('is_customer_visible', true), 'paymentAttempts', 'returnRequests']);

        return view('store.account.order-show', compact('order'));
    }

    public function returnStore(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        if (! in_array($order->status, ['delivered', 'shipped'], true)) {
            throw ValidationException::withMessages(['reason' => 'درخواست مرجوعی فقط برای سفارش‌های ارسال‌شده یا تحویل‌شده ممکن است.']);
        }
        if ($order->returnRequests()->whereIn('status', ['pending', 'approved'])->exists()) {
            throw ValidationException::withMessages(['reason' => 'برای این سفارش قبلا درخواست مرجوعی ثبت شده است.']);
        }
        ReturnRequest::create(['order_id' => $order->id, 'user_id' => $request->user()->id, 'reason' => $data['reason']]);

        return back()->with('status', 'درخواست مرجوعی شما ثبت شد و توسط پشتیبانی بررسی می‌شود.');
    }

    public function loyalty(Request $request, LoyaltyService $loyalty)
    {
        $user = $request->user();
        $account = $loyalty->accountFor($user);
        $tier = $loyalty->tierFor($account);
        $transactions = $account->transactions()->limit(50)->get();
        $tiers = \App\Models\LoyaltyTier::where('is_active', true)->orderBy('min_points')->get();
        $balance = $loyalty->realBalance($user);
        $referrals = \App\Models\Referral::where('referrer_id', $user->id)->with('referee')->latest()->get();

        return view('store.account.loyalty', compact('account', 'tier', 'transactions', 'tiers', 'balance', 'referrals'));
    }

    public function notifications(Request $request)
    {
        $notifications = UserNotification::where('user_id', $request->user()->id)->where('channel', '!=', 'admin')->latest()->paginate(15);

        return view('store.account.notifications', compact('notifications'));
    }

    public function notificationsRead(Request $request)
    {
        UserNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', 'همه اعلان‌ها خوانده شدند.');
    }

    public function security(Request $request)
    {
        $sessions = [];
        if (config('session.driver') === 'database') {
            $sessions = DB::table('sessions')->where('user_id', $request->user()->id)->orderByDesc('last_activity')->get();
        }

        return view('store.account.security', compact('sessions'));
    }

    public function revokeOtherSessions(Request $request)
    {
        if (config('session.driver') === 'database') {
            DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        }

        return back()->with('status', 'سایر نشست‌های فعال شما بسته شدند.');
    }

    public function logout(Request $request, CartService $carts)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $carts->sessionKey();

        return redirect()->route('home');
    }
}
