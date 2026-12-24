<?php

namespace Tests\Feature;

use App\Models\LoyaltyAllocation;
use App\Models\LoyaltyLot;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use App\Services\LoyaltyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyBackfillTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_forward_migration_backfills_legacy_v101_transactions_deterministically(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $account = app(LoyaltyService::class)->accountFor($user);

        // Remove lots/allocations and create raw v1.0.1-style ledger rows with no lot metadata.
        Schema::disableForeignKeyConstraints();
        DB::table('loyalty_allocations')->delete();
        DB::table('loyalty_lots')->delete();
        DB::table('loyalty_transactions')->delete();
        Schema::enableForeignKeyConstraints();

        $now = now();
        DB::table('loyalty_transactions')->insert([
            ['loyalty_account_id' => $account->id, 'points' => 200, 'type' => 'earn', 'reason' => 'legacy earn', 'order_id' => null, 'is_test' => false, 'created_at' => $now, 'idempotency_key' => 'legacy-earn'],
            ['loyalty_account_id' => $account->id, 'points' => 60, 'type' => 'redeem', 'reason' => 'legacy redeem', 'order_id' => null, 'is_test' => false, 'created_at' => $now, 'idempotency_key' => 'legacy-redeem'],
        ]);
        $account->update(['points_balance' => 140, 'lifetime_points' => 200]);

        $migration = require database_path('migrations/2026_12_26_000400_loyalty_lots_and_debt.php');
        $migration->up();

        $lot = LoyaltyLot::where('is_test', false)->firstOrFail();
        $this->assertSame(200, (int) $lot->points_original);
        $this->assertSame(140, (int) $lot->points_remaining);
        $this->assertSame(60, (int) LoyaltyAllocation::where('loyalty_lot_id', $lot->id)->sum('points'));
        $this->assertSame(2, LoyaltyTransaction::where('loyalty_account_id', $account->id)->count());

        // Existing account and user rows are preserved.
        $this->assertSame(140, (int) $account->fresh()->points_balance);
        $this->assertSame(200, (int) $account->fresh()->lifetime_points);
        $this->assertSame(140, app(LoyaltyService::class)->realBalance($user));
        $this->assertSame(0, app(LoyaltyService::class)->debt($user));
        $this->assertSame(140, (int) LoyaltyLot::where('is_test', false)->sum('points_remaining'));
    }

    public function test_backfill_creates_lots_with_negative_carry_as_debt_repayment(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $account = app(LoyaltyService::class)->accountFor($user);
        Schema::disableForeignKeyConstraints();
        DB::table('loyalty_allocations')->delete();
        DB::table('loyalty_lots')->delete();
        DB::table('loyalty_transactions')->delete();
        Schema::enableForeignKeyConstraints();

        $now = now();
        DB::table('loyalty_transactions')->insert([
            ['loyalty_account_id' => $account->id, 'points' => -200, 'type' => 'adjust', 'reason' => 'legacy debt', 'order_id' => null, 'is_test' => false, 'created_at' => $now, 'idempotency_key' => 'legacy-debt'],
            ['loyalty_account_id' => $account->id, 'points' => 150, 'type' => 'earn', 'reason' => 'legacy earn', 'order_id' => null, 'is_test' => false, 'created_at' => $now, 'idempotency_key' => 'legacy-earn-2'],
        ]);

        $migration = require database_path('migrations/2026_12_26_000400_loyalty_lots_and_debt.php');
        $migration->up();

        $lot = LoyaltyLot::firstOrFail();
        $this->assertSame(150, (int) $lot->points_original);
        $this->assertSame(0, (int) $lot->points_remaining);
        $this->assertSame(0, app(LoyaltyService::class)->realBalance($user));
        $this->assertSame(50, app(LoyaltyService::class)->debt($user));
    }
}
