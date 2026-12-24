<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\RecentlyViewed;
use App\Models\ReturnRequest;
use App\Models\UserNotification;
use App\Services\CartService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();
        $user->load('profile');
        $orders = $user->orders()->latest()->limit(5)->get();
        $stats = [
            'orders' => $user->orders()->count(),
            'active' => $user->orders()->whereNotIn('status', ['delivered', 'cancelled', 'refunded'])->count(),
            'wishlist' => $user->wishlist()->count(),
        ];
        $unread = UserNotification::where('user_id', $user->id)->whereNull('read_at')->count();
        $recent = RecentlyViewed::where('session_key', session()->getId())->with('product.images')->latest('viewed_at')->limit(4)->get()->pluck('product')->filter();

        return view('store.account.dashboard', compact('user', 'orders', 'stats', 'unread', 'recent'));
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
        abort_unless((int) $order->user_id === (int) $request->user()->id, 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $windowDays = (int) setting('return_window_days', 7);

        try {
            DB::transaction(function () use ($order, $request, $data, $windowDays) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                abort_unless((int) $locked->user_id === (int) $request->user()->id, 403);

                if ($windowDays <= 0) {
                    throw ValidationException::withMessages(['reason' => 'امکان ثبت درخواست مرجوعی برای این فروشگاه فعال نیست.']);
                }
                if ($locked->status !== 'delivered' || ! $locked->delivered_at) {
                    throw ValidationException::withMessages(['reason' => 'درخواست مرجوعی فقط پس از تحویل سفارش ممکن است.']);
                }
                if (! $locked->isPaid()) {
                    throw ValidationException::withMessages(['reason' => 'برای سفارش پرداخت‌نشده امکان مرجوعی وجود ندارد.']);
                }
                $deadline = $locked->delivered_at->copy()->addDays($windowDays)->endOfDay();
                if (now()->gt($deadline)) {
                    throw ValidationException::withMessages(['reason' => 'مهلت '.$windowDays.' روزه مرجوعی پس از تحویل به پایان رسیده است.']);
                }
                if ($locked->returnRequests()->whereIn('status', ['pending', 'approved'])->exists()) {
                    throw ValidationException::withMessages(['reason' => 'برای این سفارش قبلا درخواست مرجوعی فعال ثبت شده است.']);
                }
                ReturnRequest::create([
                    'order_id' => $locked->id,
                    'user_id' => $request->user()->id,
                    'reason' => $data['reason'],
                    'status' => 'pending',
                    'active_lock' => true,
                ]);
            });
        } catch (QueryException $e) {
            if ($this->isDuplicateActiveReturn($e)) {
                throw ValidationException::withMessages(['reason' => 'برای این سفارش قبلا درخواست مرجوعی فعال ثبت شده است.']);
            }
            Log::error('Return request database failure', [
                'order_id' => $order->id,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);
            throw $e;
        }

        return back()->with('status', 'درخواست مرجوعی شما ثبت شد و توسط پشتیبانی بررسی می‌شود.');
    }

    /**
     * Only the known unique active-return conflict is a customer validation
     * error. Unrelated database errors must propagate and be logged.
     */
    private function isDuplicateActiveReturn(QueryException $e): bool
    {
        $code = (string) $e->getCode();
        if (! str_starts_with($code, '23')) {
            return false;
        }
        $message = $e->getMessage();

        return str_contains($message, 'return_requests_order_id_active_lock_unique')
            || str_contains($message, 'return_requests.order_id, return_requests.active_lock');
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

        return back()->with('status', 'سایر نشست‌های فعال شما بسته شد.');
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
