<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ReturnsAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function order(User $user, string $status, string $paymentStatus = 'paid'): Order
    {
        return Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => $status, 'payment_status' => $paymentStatus,
            'subtotal' => 100000, 'discount_total' => 0, 'shipping_cost' => 0,
            'gift_card_amount' => 0, 'total' => 100000, 'is_test_transaction' => false,
        ]);
    }

    public function test_audit_lists_inconsistent_legacy_returns_without_changing_data(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();

        // Legacy inconsistent: approved but order never moved to return_requested.
        $legacyOrder = $this->order($user, 'delivered');
        $legacy = ReturnRequest::create(['order_id' => $legacyOrder->id, 'user_id' => $user->id, 'reason' => 'قدیمی', 'status' => 'approved']);

        // Inconsistent payment status on approved return.
        $badPayOrder = $this->order($user, 'return_requested', 'unpaid');
        $badPay = ReturnRequest::create(['order_id' => $badPayOrder->id, 'user_id' => $user->id, 'reason' => 'پرداخت نامعتبر', 'status' => 'approved']);

        // Consistent approved return must not be listed.
        $goodOrder = $this->order($user, 'return_requested');
        $good = ReturnRequest::create(['order_id' => $goodOrder->id, 'user_id' => $user->id, 'reason' => 'سالم', 'status' => 'approved']);

        // Completed return against delivered order is inconsistent.
        $completedOrder = $this->order($user, 'delivered');
        $completed = ReturnRequest::create(['order_id' => $completedOrder->id, 'user_id' => $user->id, 'reason' => 'تکمیل ناسازگار', 'status' => 'completed']);

        Artisan::call('eli:returns-audit', ['--json' => true]);
        $report = json_decode(trim(Artisan::output()), true);

        $this->assertSame(4, $report['checked']);
        $ids = array_column($report['inconsistent'], 'return_id');
        $this->assertContains($legacy->id, $ids);
        $this->assertContains($badPay->id, $ids);
        $this->assertContains($completed->id, $ids);
        $this->assertNotContains($good->id, $ids);

        $byId = collect($report['inconsistent'])->keyBy('return_id');
        $this->assertSame($legacyOrder->id, $byId[$legacy->id]['order_id']);
        $this->assertContains('approved_but_order_status_is_delivered', $byId[$legacy->id]['reasons']);
        $this->assertContains('invalid_payment_status_unpaid', $byId[$badPay->id]['reasons']);
        $this->assertContains('completed_but_order_status_is_delivered', $byId[$completed->id]['reasons']);

        // Read-only: nothing was changed by the audit.
        $this->assertSame('delivered', $legacyOrder->fresh()->status);
        $this->assertSame('approved', $legacy->fresh()->status);
        $this->assertSame('delivered', $completedOrder->fresh()->status);
        $this->assertSame('completed', $completed->fresh()->status);

        // Human-readable mode also succeeds and lists order/request.
        $this->artisan('eli:returns-audit')
            ->expectsOutputToContain('read-only')
            ->expectsOutputToContain('No data was changed')
            ->assertSuccessful();
    }
}
