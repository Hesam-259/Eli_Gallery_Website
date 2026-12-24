<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReturnExceptionAndStateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function customer(): User
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    private function deliveredOrder(User $user, string $paymentStatus = 'paid'): Order
    {
        return Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'delivered', 'payment_status' => $paymentStatus,
            'subtotal' => 200000, 'total' => 200000, 'is_test_transaction' => $paymentStatus === 'paid_test',
            'paid_at' => in_array($paymentStatus, ['paid', 'paid_test'], true) ? now() : null,
            'delivered_at' => now(),
        ]);
    }

    private function pendingReturn(Order $order, User $user): ReturnRequest
    {
        return ReturnRequest::create([
            'order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'اندازه مناسب نیست و مرجوع می‌کنم',
            'status' => 'pending', 'active_lock' => true,
        ]);
    }

    public function test_duplicate_active_return_is_a_validation_error_and_only_one_row_exists(): void
    {
        $user = $this->customer();
        $order = $this->deliveredOrder($user);
        $this->pendingReturn($order, $user);

        $response = $this->post(route('account.orders.return', $order), ['reason' => 'درخواست تکراری مرجوعی برای همان سفارش']);
        $response->assertSessionHasErrors('reason');
        $this->assertSame(1, ReturnRequest::where('order_id', $order->id)->count());
        $this->assertSame('برای این سفارش قبلا درخواست مرجوعی فعال ثبت شده است.', session('errors')->first('reason'));
    }

    public function test_unrelated_database_failure_is_not_misreported_as_duplicate_and_is_logged(): void
    {
        $user = $this->customer();
        $order = $this->deliveredOrder($user);
        $this->withoutExceptionHandling();
        Log::spy();
        // Simulate an unrelated database failure during the model insert in a
        // database-agnostic way (no SQL trigger syntax differences).
        ReturnRequest::creating(function () {
            throw new QueryException('mysql', 'select 1', [], new \PDOException('SQLSTATE[42000]: simulated unrelated database failure'));
        });

        try {
            $this->post(route('account.orders.return', $order), ['reason' => 'simulate-db-error and enough length text']);
            $this->fail('Unrelated DB failure must not be converted to a validation error.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('simulated unrelated database failure', $e->getMessage());
        }
        $this->assertSame(0, ReturnRequest::where('order_id', $order->id)->count());
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Return request database failure' && (int) ($context['order_id'] ?? 0) === $order->id);
    }

    public function test_customer_can_resubmit_after_rejection(): void
    {
        $user = $this->customer();
        $order = $this->deliveredOrder($user);
        $this->post(route('account.orders.return', $order), ['reason' => 'درخواست اولیه مرجوعی قابل قبول'])->assertSessionHasNoErrors();
        $return = ReturnRequest::where('order_id', $order->id)->firstOrFail();
        $orders = app(OrderService::class);
        $orders->approveReturn($return, 1);
        $orders->rejectReturn($return->fresh(), 1);
        $this->assertSame('delivered', $order->fresh()->status);

        $this->post(route('account.orders.return', $order), ['reason' => 'درخواست دوم پس از رد شدن اولیه'])->assertSessionHasNoErrors();
        $this->assertSame(2, ReturnRequest::where('order_id', $order->id)->count());
        $this->assertSame(1, ReturnRequest::where('order_id', $order->id)->where('status', 'pending')->count());
    }

    public function test_approve_rejects_unpaid_payment_state_without_changing_return_or_order(): void
    {
        $user = $this->customer();
        $order = $this->deliveredOrder($user, 'unpaid');
        $return = $this->pendingReturn($order, $user);

        try {
            app(OrderService::class)->approveReturn($return, 1);
            $this->fail('Unpaid order must not be approved for return.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('return', $e->errors());
        }
        $this->assertSame('pending', $return->fresh()->status);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame(0, OrderRefund::where('order_id', $order->id)->count());
    }

    public function test_approve_rejects_incompatible_order_states(): void
    {
        $user = $this->customer();
        foreach (['cancelled' => 'unpaid', 'payment_confirmed' => 'paid', 'returned' => 'paid', 'refunded' => 'refunded'] as $status => $payment) {
            $order = $this->deliveredOrder($user, $payment);
            $order->update(['status' => $status]);
            $return = $this->pendingReturn($order, $user);
            try {
                app(OrderService::class)->approveReturn($return, 1);
                $this->fail("Order status {$status} must not be approved for return.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('return', $e->errors());
            }
            $this->assertSame('pending', $return->fresh()->status, "return for {$status}");
            $this->assertSame($status, $order->fresh()->status, "order {$status}");
        }
    }

    public function test_approve_rejects_rejected_return_and_is_idempotent_for_approved_and_completed(): void
    {
        $user = $this->customer();
        $order = $this->deliveredOrder($user);
        $return = $this->pendingReturn($order, $user);
        $orders = app(OrderService::class);
        $orders->approveReturn($return, 1);
        $again = $orders->approveReturn($return->fresh(), 1);
        $this->assertSame('approved', $again->status);
        $this->assertSame('return_requested', $order->fresh()->status);
        $this->assertSame('delivered', $again->order_status_before);

        $orders->completeReturn($return->fresh(), 1);
        $completedAgain = $orders->completeReturn($return->fresh(), 1);
        $this->assertSame('completed', $completedAgain->status);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame(1, OrderRefund::where('order_id', $order->id)->where('type', 'real_payment')->count());

        // A rejected return cannot be approved or completed later.
        $order2 = $this->deliveredOrder($user);
        $rejected = $this->pendingReturn($order2, $user);
        $orders->rejectReturn($rejected, 1);
        foreach (['approveReturn', 'completeReturn'] as $method) {
            try {
                $orders->{$method}($rejected->fresh(), 1);
                $this->fail("Rejected return must not pass {$method}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('return', $e->errors());
            }
        }
        $this->assertSame('rejected', $rejected->fresh()->status);
    }

    public function test_concurrent_order_state_change_before_approval_is_rejected(): void
    {
        $user = $this->customer();
        $order = $this->deliveredOrder($user);
        $return = $this->pendingReturn($order, $user);
        // Another admin moved the order to returned before this approval runs.
        $order->update(['status' => 'returned']);

        try {
            app(OrderService::class)->approveReturn($return, 1);
            $this->fail('Approval must re-check the locked order state.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('return', $e->errors());
        }
        $this->assertSame('pending', $return->fresh()->status);
        $this->assertSame('returned', $order->fresh()->status);
    }

    public function test_complete_requires_approved_return_and_return_requested_order(): void
    {
        $user = $this->customer();
        $order = $this->deliveredOrder($user);
        $return = ReturnRequest::create([
            'order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'درخواست تایید نشده مرجوعی',
            'status' => 'approved', 'active_lock' => true,
        ]);
        // Approved row attached to a delivered order (not moved to return_requested) must not complete.
        try {
            app(OrderService::class)->completeReturn($return, 1);
            $this->fail('completeReturn must require return_requested order state.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('return', $e->errors());
        }
        $this->assertSame('approved', $return->fresh()->status);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame(0, OrderRefund::where('order_id', $order->id)->count());
    }
}
