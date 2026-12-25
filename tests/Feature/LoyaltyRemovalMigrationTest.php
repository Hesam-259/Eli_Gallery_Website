<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyRemovalMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function rollbackRemoval(): void
    {
        // v1.0.4 adds one later migration; roll back both to reach the v1.0.2 state.
        $this->artisan('migrate:rollback', ['--step' => 2])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('loyalty_accounts'));
        $this->assertTrue(Schema::hasTable('loyalty_lots'));
        $this->assertTrue(Schema::hasColumn('orders', 'loyalty_discount'));
        $this->assertTrue(Schema::hasColumn('customer_profiles', 'referral_code'));
    }

    /**
     * Build a realistic v1.0.2 database with loyalty history, including stale
     * reversal rows, expired lots, debt and referral rewards.
     */
    private function seedLegacyState(): array
    {
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($customer);
        $referrer = User::where('mobile', '09120000000')->firstOrFail();
        $other = User::where('mobile', '09129990001')->first() ?? User::create(['mobile' => '09129990001', 'name' => 'معرف قدیمی', 'is_active' => true]);

        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 2))->firstOrFail();
        $variant = $product->variants()->where('stock_quantity', '>', 2)->firstOrFail();
        $cart = app(CartService::class);
        $cart->add($product->id, $variant->id, 1);
        $method = ShippingMethod::where('is_active', true)->firstOrFail();
        $order = app(OrderService::class)->placeOrder($cart->cart(), ['receiver_name' => 'تست'], $method, $customer);
        $original = $order->only(['subtotal', 'discount_total', 'shipping_cost', 'gift_card_amount', 'total', 'status', 'payment_status']);

        DB::table('orders')->where('id', $order->id)->update([
            'loyalty_discount' => 15000,
            'loyalty_points_redeemed' => 150,
            'loyalty_points_earned' => 320,
            // Historical snapshot values must remain byte-for-byte unchanged after migration.
            'total' => $order->total,
        ]);
        DB::table('customer_profiles')->where('user_id', $customer->id)->update([
            'referral_code' => 'REF-OLD-1',
            'referred_by' => $other->id,
            'first_name' => 'سارا',
        ]);
        foreach ([
            'loyalty_enabled' => '1',
            'loyalty_points_per_toman' => '1000',
            'referral_reward_points' => '200',
            'store_name' => 'الی گالری',
        ] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        $accountId = DB::table('loyalty_accounts')->insertGetId([
            'user_id' => $customer->id, 'points_balance' => -50, 'lifetime_points' => 700,
            'tier_slug' => 'gold', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $earnId = DB::table('loyalty_transactions')->insertGetId([
            'loyalty_account_id' => $accountId, 'points' => 500, 'type' => 'earn',
            'reason' => 'خرید قدیمی', 'order_id' => $order->id, 'is_test' => false,
            'created_at' => now()->subMonths(3), 'idempotency_key' => 'earn:legacy:1',
        ]);
        $reverseId = DB::table('loyalty_transactions')->insertGetId([
            'loyalty_account_id' => $accountId, 'points' => 0, 'type' => 'reversal',
            'reason' => 'reversal ناقص v1.0.1', 'order_id' => $order->id, 'is_test' => false,
            'reversal_of_id' => $earnId, 'created_at' => now()->subMonths(2),
        ]);
        DB::table('loyalty_transactions')->insert([
            'loyalty_account_id' => $accountId, 'points' => -200, 'type' => 'redeem',
            'reason' => 'مصرف قدیمی', 'is_test' => false, 'created_at' => now()->subMonth(),
        ]);
        $lotId = DB::table('loyalty_lots')->insertGetId([
            'loyalty_account_id' => $accountId, 'source_transaction_id' => $earnId,
            'is_test' => false, 'points_original' => 500, 'points_remaining' => 0,
            'points_expired' => 500, 'expires_at' => now()->subDays(10),
            'expired_at' => now()->subDays(10), 'created_at' => now()->subMonths(3),
        ]);
        DB::table('loyalty_lots')->insert([
            'loyalty_account_id' => $accountId, 'source_transaction_id' => $reverseId,
            'is_test' => false, 'points_original' => 0, 'points_remaining' => 0,
            'points_expired' => 0, 'created_at' => now()->subMonths(2),
        ]);
        DB::table('loyalty_allocations')->insert([
            'loyalty_transaction_id' => $reverseId, 'loyalty_lot_id' => $lotId,
            'points' => 10, 'created_at' => now(),
        ]);
        DB::table('referrals')->insert([
            'referrer_id' => $other->id, 'referee_id' => $customer->id, 'code' => 'REF-OLD-1',
            'status' => 'completed', 'reward_points' => 200, 'completed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('loyalty_tiers')->insert([
            'name' => 'طلایی', 'slug' => 'gold', 'min_points' => 2000, 'earning_multiplier' => 1.25,
            'discount_percent' => 5, 'is_active' => true, 'sort_order' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $review = Review::updateOrCreate(
            ['product_id' => $product->id, 'user_id' => $customer->id],
            ['rating' => 5, 'title' => 'عالی', 'body' => 'کیفیت خوب', 'status' => 'approved']
        );

        return compact('customer', 'other', 'product', 'variant', 'order', 'original', 'review');
    }

    public function test_preflight_is_read_only_and_reports_loyalty_and_preserved_counts(): void
    {
        $this->rollbackRemoval();
        $state = $this->seedLegacyState();
        $beforeOrders = DB::table('orders')->count();
        $beforeLoyalty = DB::table('loyalty_transactions')->count();

        Artisan::call('eli:loyalty-removal-preflight', ['--json' => true]);
        $report = json_decode(trim(Artisan::output()), true);

        $this->assertTrue($report['tables']['loyalty_accounts']['exists']);
        $this->assertSame(1, $report['tables']['loyalty_accounts']['rows']);
        $this->assertSame(3, $report['tables']['loyalty_transactions']['rows']);
        $this->assertTrue($report['order_columns']['loyalty_discount']);
        $this->assertTrue($report['profile_columns']['referral_code']);
        $this->assertContains('loyalty_enabled', $report['settings_keys']);
        $this->assertContains('referral_reward_points', $report['settings_keys']);
        $this->assertSame($beforeOrders, $report['preserved']['orders']);
        $this->assertArrayHasKey('gift_cards', $report['preserved']);
        $this->assertArrayHasKey('reviews', $report['preserved']);

        // Read-only: nothing changed.
        $this->assertSame($beforeLoyalty, DB::table('loyalty_transactions')->count());
        $this->assertSame('REF-OLD-1', DB::table('customer_profiles')->where('user_id', $state['customer']->id)->value('referral_code'));
    }

    public function test_upgrade_preserves_all_non_loyalty_records_and_historical_order_amounts(): void
    {
        $this->rollbackRemoval();
        $state = $this->seedLegacyState();

        $counts = [
            'users' => DB::table('users')->count(),
            'orders' => DB::table('orders')->count(),
            'order_items' => DB::table('order_items')->count(),
            'payment_attempts' => DB::table('payment_attempts')->count(),
            'products' => DB::table('products')->count(),
            'product_variants' => DB::table('product_variants')->count(),
            'reviews' => DB::table('reviews')->count(),
        ];
        $orderBefore = DB::table('orders')->where('id', $state['order']->id)->first();
        $stockBefore = (int) DB::table('product_variants')->where('id', $state['variant']->id)->value('stock_quantity');
        $productRatingBefore = DB::table('reviews')->where('product_id', $state['product']->id)->avg('rating');

        $this->artisan('migrate')->assertSuccessful();

        foreach (['loyalty_allocations', 'loyalty_lots', 'loyalty_transactions', 'loyalty_accounts', 'referrals', 'loyalty_tiers'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table.' must be removed');
        }
        foreach (['loyalty_discount', 'loyalty_points_redeemed', 'loyalty_points_earned'] as $column) {
            $this->assertFalse(Schema::hasColumn('orders', $column), $column.' must be removed');
        }
        foreach (['referral_code', 'referred_by'] as $column) {
            $this->assertFalse(Schema::hasColumn('customer_profiles', $column), $column.' must be removed');
        }
        $this->assertSame(0, DB::table('settings')->where('key', 'like', 'loyalty_%')->orWhere('key', 'like', 'referral_%')->count());
        $this->assertSame('الی گالری', DB::table('settings')->where('key', 'store_name')->value('value'));

        foreach ($counts as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), $table.' row count must be preserved');
        }
        $orderAfter = DB::table('orders')->where('id', $state['order']->id)->first();
        foreach (['order_number', 'user_id', 'status', 'payment_status', 'subtotal', 'discount_total', 'shipping_cost', 'gift_card_amount', 'total', 'coupon_code'] as $field) {
            $this->assertEquals($orderBefore->{$field}, $orderAfter->{$field}, 'Order field '.$field.' must not change');
        }
        $this->assertSame($stockBefore, (int) DB::table('product_variants')->where('id', $state['variant']->id)->value('stock_quantity'));
        $this->assertEquals($productRatingBefore, DB::table('reviews')->where('product_id', $state['product']->id)->avg('rating'));
        $this->assertSame('سارا', DB::table('customer_profiles')->where('user_id', $state['customer']->id)->value('first_name'));
        $this->assertNotNull($state['review']->fresh());
    }

    public function test_rollback_and_re_migrate_and_partial_failure_retry_are_safe(): void
    {
        // First normal rollback/re-migrate cycle.
        $this->rollbackRemoval();
        $this->seedLegacyState();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertFalse(Schema::hasTable('loyalty_accounts'));

        // Roll back again, then simulate a partially completed previous removal run.
        $this->rollbackRemoval();
        $this->seedLegacyState();
        Schema::dropIfExists('loyalty_allocations');
        Schema::dropIfExists('loyalty_lots');
        // Simulate one order column already removed (partial DDL), which MySQL may leave behind.
        Schema::table('orders', fn ($table) => $table->dropColumn('loyalty_points_earned'));

        $this->artisan('migrate')->assertSuccessful();
        $this->assertFalse(Schema::hasTable('loyalty_accounts'));
        $this->assertFalse(Schema::hasColumn('orders', 'loyalty_discount'));
        $this->assertFalse(Schema::hasColumn('customer_profiles', 'referral_code'));

        // Running the removal migration again on a clean schema is a no-op.
        $migration = require database_path('migrations/2026_12_27_000500_remove_loyalty.php');
        $migration->up();
        $this->assertFalse(Schema::hasTable('loyalty_accounts'));
    }
}
