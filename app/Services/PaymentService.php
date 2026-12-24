<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\PaymentAttempt;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payment gateway contract. A real Iranian provider (ZarinPal, IDPay, ...) must
 * implement this interface in a future release. The only active adapter is FakeTestGateway.
 */
interface PaymentGateway
{
    public function name(): string;

    public function isTest(): bool;
}

class FakeTestGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function isTest(): bool
    {
        return true;
    }
}

class PaymentService
{
    public function __construct(
        private OrderService $orders,
        private InventoryService $inventory,
        private LoyaltyService $loyalty,
        private NotificationService $notifications,
    ) {
    }

    public function gateway(): PaymentGateway
    {
        // Only the simulated test gateway exists in this release.
        return new FakeTestGateway;
    }

    /**
     * Return (or create) a pending test payment attempt for an order.
     * A row lock on the order makes repeated requests idempotent.
     */
    public function start(Order $order): PaymentAttempt
    {
        return DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $pending = $order->paymentAttempts()->where('status', 'pending')->latest('id')->first();
            if ($pending) {
                return $pending;
            }
            $success = $order->paymentAttempts()->where('status', 'success')->latest('id')->first();
            if ($success) {
                return $success;
            }
            $count = $order->paymentAttempts()->count();
            $attempt = PaymentAttempt::create([
                'order_id' => $order->id, 'gateway' => 'fake', 'amount' => (int) $order->total, 'status' => 'pending',
                'reference' => 'TEST-'.strtoupper(bin2hex(random_bytes(8))),
                'idempotency_key' => $order->order_number.'-'.($count + 1), 'is_test' => true,
            ]);

            if ((int) $order->total === 0 && $order->status === 'awaiting_payment') {
                // Fully covered by gift card / points: mark as paid test order immediately.
                $this->simulate($attempt, 'success');

                return $attempt->fresh();
            }

            return $attempt;
        });
    }

    /**
     * Simulate the test gateway callback. Idempotent and server-verified.
     *
     * @return array{status:string, duplicate:bool}
     */
    public function simulate(PaymentAttempt $attempt, string $outcome): array
    {
        if (! in_array($outcome, ['success', 'failed', 'cancelled', 'expired'], true)) {
            throw ValidationException::withMessages(['outcome' => 'نتیجه پرداخت نامعتبر است.']);
        }

        return DB::transaction(function () use ($attempt, $outcome) {
            $attempt = PaymentAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $order = Order::whereKey($attempt->order_id)->lockForUpdate()->firstOrFail();

            // Duplicate callback: never apply side effects twice.
            if ($attempt->status !== 'pending') {
                return ['status' => $attempt->status, 'duplicate' => true];
            }
            if ((int) $attempt->amount !== (int) $order->total) {
                $attempt->update(['status' => 'failed', 'failure_reason' => 'amount_mismatch']);

                return ['status' => 'failed', 'duplicate' => false];
            }
            if ($order->status !== 'awaiting_payment') {
                $attempt->update(['status' => 'failed', 'failure_reason' => 'order_not_awaiting_payment']);

                return ['status' => 'failed', 'duplicate' => false];
            }

            if ($outcome === 'success') {
                $isTest = (bool) $attempt->is_test;
                $attempt->update(['status' => 'success', 'paid_at' => now(), 'payload' => ['simulated' => $isTest]]);
                $order->update([
                    'payment_status' => $isTest ? 'paid_test' : 'paid',
                    'paid_at' => now(),
                    'is_test_transaction' => $isTest,
                    'status' => 'payment_confirmed',
                ]);
                OrderEvent::create([
                    'order_id' => $order->id, 'from_status' => 'awaiting_payment', 'to_status' => 'payment_confirmed',
                    'note' => $isTest
                        ? 'پرداخت آزمایشی با موفقیت ثبت شد (بدون پرداخت واقعی).'
                        : 'پرداخت سفارش با موفقیت تایید شد.',
                    'actor_type' => 'system', 'is_customer_visible' => true, 'created_at' => now(),
                ]);

                // Sandbox policy: test transactions never permanently consume real stock or sold counts.
                $this->inventory->commitOrder($order);
                if (! $isTest) {
                    foreach ($order->items()->get() as $item) {
                        if ($item->product_id) {
                            Product::whereKey($item->product_id)->increment('sold_count', $item->quantity);
                        }
                    }
                }
                $this->loyalty->earnForOrder($order, $isTest);
                if (! $isTest) {
                    $this->loyalty->completeReferral($order->user, $order);
                }
                $this->notifications->notify(
                    $order->user,
                    ($isTest ? 'پرداخت آزمایشی سفارش ' : 'پرداخت سفارش ').$order->order_number,
                    $isTest
                        ? 'پرداخت آزمایشی سفارش شما با موفقیت ثبت شد. این تراکنش آزمایشی است و پول واقعی جابه‌جا نشده است.'
                        : 'پرداخت سفارش شما با موفقیت ثبت شد.',
                    route('account.orders.show', $order->id)
                );
                $this->notifications->notifyAdmins(
                    'سفارش جدید ثبت شد',
                    'سفارش '.$order->order_number.' با مبلغ '.toman($order->total).' ثبت شد.'
                );

                return ['status' => 'success', 'duplicate' => false];
            }

            if ($outcome === 'expired') {
                $attempt->update(['status' => 'expired', 'failure_reason' => 'simulated_expiry']);
                $this->orders->cancelUnpaidOrder($order, 'انقضای مهلت پرداخت آزمایشی');

                return ['status' => 'expired', 'duplicate' => false];
            }

            $attempt->update([
                'status' => $outcome,
                'failure_reason' => $outcome === 'cancelled' ? 'simulated_cancel' : 'simulated_failure',
            ]);

            return ['status' => $outcome, 'duplicate' => false];
        });
    }
}
