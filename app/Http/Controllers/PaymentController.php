<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\PaymentService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    /**
     * Test gateway page. Clearly labelled as a simulation; no money moves.
     */
    public function show(Request $request, PaymentAttempt $attempt)
    {
        $order = $attempt->order;
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($attempt->is_test, 404);

        return $this->layout('store.payment-test', compact('attempt', 'order'), ['title' => 'پرداخت آزمایشی | '.setting('store_name', 'الی گالری')]);
    }

    public function callback(Request $request, PaymentAttempt $attempt)
    {
        $order = $attempt->order;
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($attempt->is_test, 404);

        $outcome = (string) $request->input('outcome');
        abort_unless(in_array($outcome, ['success', 'failed', 'cancelled', 'expired'], true), 422);

        $result = $this->payments->simulate($attempt, $outcome);

        if ($result['status'] === 'success') {
            return redirect()->route('payment.result', $order)->with('status', 'success');
        }
        if ($result['status'] === 'expired') {
            return redirect()->route('account.orders.show', $order)->with('error', 'مهلت پرداخت آزمایشی به پایان رسید و سفارش لغو شد.');
        }
        if ($result['status'] === 'failed') {
            return redirect()->route('payment.test', $attempt->reference)->with('error', 'پرداخت آزمایشی ناموفق بود. می‌توانید دوباره تلاش کنید.');
        }
        if ($result['status'] === 'cancelled') {
            return redirect()->route('payment.test', $attempt->reference)->with('error', 'پرداخت آزمایشی لغو شد. سفارش شما هنوز در انتظار پرداخت است.');
        }

        return redirect()->route('payment.result', $order);
    }

    public function result(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        $order->load(['items', 'events' => fn ($q) => $q->where('is_customer_visible', true)]);

        return $this->layout('store.order-result', compact('order'), ['title' => 'نتیجه پرداخت | '.setting('store_name', 'الی گالری')]);
    }
}
