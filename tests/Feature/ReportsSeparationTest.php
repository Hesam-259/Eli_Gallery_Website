<?php

namespace Tests\Feature;

use App\Livewire\Admin\Reports;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsSeparationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function makeOrder(User $user, array $attrs): Order
    {
        return Order::create(array_merge([
            'order_number' => Order::generateNumber(),
            'user_id' => $user->id,
            'status' => 'payment_confirmed',
            'payment_status' => 'unpaid',
            'subtotal' => 0,
            'discount_total' => 0,
            'shipping_cost' => 0,
            'loyalty_discount' => 0,
            'gift_card_amount' => 0,
            'total' => 0,
            'shipping_method_name' => 'پست پیشتاز',
            'is_test_transaction' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));
    }

    private function seedMixedData(): array
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $product = Product::active()->firstOrFail();
        $coupon = Coupon::where('code', 'WELCOME10')->firstOrFail();

        $realPaid = $this->makeOrder($user, [
            'payment_status' => 'paid', 'status' => 'payment_confirmed', 'subtotal' => 2000000,
            'discount_total' => 10000, 'shipping_cost' => 50000, 'total' => 1000000, 'paid_at' => now(),
        ]);
        OrderItem::create(['order_id' => $realPaid->id, 'product_id' => $product->id, 'product_name' => $product->name, 'unit_price' => 1000000, 'quantity' => 2, 'line_total' => 2000000]);

        $testPaid = $this->makeOrder($user, [
            'payment_status' => 'paid_test', 'status' => 'payment_confirmed', 'subtotal' => 500000,
            'shipping_cost' => 65000, 'total' => 500000, 'is_test_transaction' => true, 'paid_at' => now(),
        ]);
        OrderItem::create(['order_id' => $testPaid->id, 'product_id' => $product->id, 'product_name' => $product->name, 'unit_price' => 500000, 'quantity' => 3, 'line_total' => 1500000]);

        // Unpaid, cancelled and refunded orders must never count as real paid sales.
        $this->makeOrder($user, ['status' => 'awaiting_payment', 'payment_status' => 'unpaid', 'total' => 700000]);
        $this->makeOrder($user, ['status' => 'cancelled', 'payment_status' => 'unpaid', 'total' => 800000]);
        $this->makeOrder($user, ['status' => 'refunded', 'payment_status' => 'refunded', 'total' => 2000000]);
        $this->makeOrder($user, ['status' => 'refunded', 'payment_status' => 'refunded', 'total' => 300000, 'is_test_transaction' => true]);

        CouponUsage::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'order_id' => $realPaid->id, 'amount' => 10000, 'used_at' => now(), 'is_test' => false]);
        CouponUsage::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'order_id' => $testPaid->id, 'amount' => 5000, 'used_at' => now(), 'is_test' => true]);

        $account = LoyaltyAccount::where('user_id', $user->id)->firstOrFail();
        LoyaltyTransaction::create(['loyalty_account_id' => $account->id, 'points' => 200, 'type' => 'earn', 'reason' => 'واقعی', 'order_id' => $realPaid->id, 'is_test' => false, 'created_at' => now()]);
        LoyaltyTransaction::create(['loyalty_account_id' => $account->id, 'points' => 300, 'type' => 'earn', 'reason' => 'آزمایشی', 'order_id' => $testPaid->id, 'is_test' => true, 'created_at' => now()]);
        LoyaltyTransaction::create(['loyalty_account_id' => $account->id, 'points' => 100, 'type' => 'redeem', 'reason' => 'واقعی', 'order_id' => $realPaid->id, 'is_test' => false, 'created_at' => now()]);
        LoyaltyTransaction::create(['loyalty_account_id' => $account->id, 'points' => 40, 'type' => 'redeem', 'reason' => 'آزمایشی', 'order_id' => $testPaid->id, 'is_test' => true, 'created_at' => now()]);
        LoyaltyTransaction::create(['loyalty_account_id' => $account->id, 'points' => -50, 'type' => 'reversal', 'reason' => 'برگشت', 'order_id' => $realPaid->id, 'is_test' => false, 'created_at' => now()]);

        return [$user, $product, $coupon, $realPaid, $testPaid];
    }

    private function csv($response): array
    {
        ob_start();
        $response->sendContent();
        $raw = (string) ob_get_clean();
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $rows = [];
        foreach (preg_split('/\r\n|\n|\r/', trim($raw)) as $line) {
            $rows[] = str_getcsv($line);
        }

        return $rows;
    }

    public function test_dashboard_separates_real_and_test_metrics(): void
    {
        $this->seedMixedData();
        $from = now()->subDays(2)->toDateString();
        $to = now()->addDay()->toDateString();

        Livewire::test(Reports::class, ['from' => $from, 'to' => $to])
            ->assertViewHas('summary', fn ($s) => $s['orders'] === 6
                && $s['real_orders'] === 4
                && $s['test_orders'] === 2
                && $s['real_paid_orders'] === 1
                && $s['test_paid_orders'] === 1
                && $s['real_revenue'] === 1000000
                && $s['test_revenue'] === 500000
                && $s['real_discounts'] === 10000
                && $s['test_discounts'] === 0
                && $s['real_refunds'] === 2000000
                && $s['test_refunds'] === 300000
                && $s['cancelled_real'] === 1
                && $s['cancelled_test'] === 0)
            ->assertViewHas('loyalty', fn ($l) => $l['earned'] === 200
                && $l['test_earned'] === 300
                && $l['redeemed'] === 100
                && $l['test_redeemed'] === 40
                && $l['reversed'] === 50)
            ->assertViewHas('topProducts', function ($rows) {
                $row = $rows->firstWhere('product_name', '!=', null);

                return $row && $row->real_qty === 2 && $row->real_revenue === 2000000
                    && $row->test_qty === 3 && $row->test_revenue === 1500000;
            })
            ->assertViewHas('couponPerf', function ($rows) {
                $c = $rows->firstWhere('code', 'WELCOME10');

                return $c && (int) $c->real_usages_count === 1 && (int) $c->test_usages_count === 1
                    && (int) $c->real_usages_sum_amount === 10000 && (int) $c->test_usages_sum_amount === 5000;
            });
    }

    public function test_csv_exports_use_the_same_real_test_definitions_as_dashboard(): void
    {
        $this->seedMixedData();
        $from = now()->subDays(2)->toDateString();
        $to = now()->addDay()->toDateString();

        $component = new Reports;
        $component->from = $from;
        $component->to = $to;

        $productsCsv = $this->csv($component->export('products'));
        $this->assertSame(
            ['name', 'stock_available', 'price', 'real_sold_in_range', 'real_revenue_in_range', 'test_sold_in_range', 'test_revenue_in_range', 'status'],
            $productsCsv[0]
        );
        $product = Product::active()->firstOrFail();
        $row = collect(array_slice($productsCsv, 1))->first(fn ($r) => $r[0] === $product->name);
        $this->assertNotNull($row);
        $this->assertSame('2', (string) $row[3]);
        $this->assertSame('2000000', (string) $row[4]);
        $this->assertSame('3', (string) $row[5]);
        $this->assertSame('1500000', (string) $row[6]);

        $customersCsv = $this->csv($component->export('customers'));
        $this->assertSame(
            ['name', 'mobile', 'email', 'status', 'real_paid_orders', 'test_paid_orders', 'real_points', 'created_at'],
            $customersCsv[0]
        );
        $customerRow = collect(array_slice($customersCsv, 1))->first(fn ($r) => $r[1] === '09120000000');
        $this->assertSame('1', (string) $customerRow[4], 'Customer export must count only non-test paid orders as real purchases');
        $this->assertSame('1', (string) $customerRow[5], 'Test paid orders must be in the separate test column');

        $ordersCsv = $this->csv($component->export('orders'));
        $this->assertContains('transaction_type', $ordersCsv[0]);
        $types = collect(array_slice($ordersCsv, 1))->pluck(4)->unique()->values()->all();
        $this->assertContains('واقعی', $types);
        $this->assertContains('آزمایشی', $types);
    }
}
