<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only preflight report before running the v1.0.3 loyalty removal migration.
 * Never changes data, schema, or settings.
 */
class EliLoyaltyRemovalPreflight extends Command
{
    protected $signature = 'eli:loyalty-removal-preflight {--json : Print machine-readable JSON}';

    protected $description = 'Report loyalty tables, columns, settings and preserved record counts before v1.0.3 removal';

    public function handle(): int
    {
        $tables = ['loyalty_allocations', 'loyalty_lots', 'loyalty_transactions', 'loyalty_accounts', 'referrals', 'loyalty_tiers'];
        $report = [
            'tables' => [],
            'order_columns' => [],
            'profile_columns' => [],
            'settings_keys' => [],
            'preserved' => [],
        ];

        foreach ($tables as $table) {
            $exists = Schema::hasTable($table);
            $report['tables'][$table] = [
                'exists' => $exists,
                'rows' => $exists ? (int) DB::table($table)->count() : 0,
            ];
        }

        foreach (['loyalty_discount', 'loyalty_points_redeemed', 'loyalty_points_earned'] as $column) {
            $report['order_columns'][$column] = Schema::hasColumn('orders', $column);
        }
        foreach (['referral_code', 'referred_by'] as $column) {
            $report['profile_columns'][$column] = Schema::hasColumn('customer_profiles', $column);
        }

        if (Schema::hasTable('settings')) {
            $report['settings_keys'] = DB::table('settings')
                ->where(fn ($q) => $q->where('key', 'like', 'loyalty_%')->orWhere('key', 'like', 'referral_%'))
                ->orderBy('key')->pluck('key')->all();
        }

        foreach (['users', 'customer_profiles', 'orders', 'order_items', 'payment_attempts', 'order_refunds', 'coupons', 'coupon_usages', 'gift_cards', 'gift_card_transactions', 'products', 'product_variants', 'stock_reservations', 'inventory_movements', 'reviews', 'return_requests', 'campaigns', 'campaign_recipients', 'support_conversations', 'support_messages'] as $table) {
            if (Schema::hasTable($table)) {
                $report['preserved'][$table] = (int) DB::table($table)->count();
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->info('Loyalty removal preflight (read-only)');
        $this->table(['Loyalty table', 'Exists', 'Rows'], collect($report['tables'])->map(fn ($v, $k) => [$k, $v['exists'] ? 'yes' : 'no', $v['rows']])->values()->all());
        $this->table(['Order column', 'Exists'], collect($report['order_columns'])->map(fn ($v, $k) => [$k, $v ? 'yes' : 'no'])->values()->all());
        $this->table(['Profile column', 'Exists'], collect($report['profile_columns'])->map(fn ($v, $k) => [$k, $v ? 'yes' : 'no'])->values()->all());
        $this->line('Loyalty/referral settings keys: '.($report['settings_keys'] === [] ? '(none)' : implode(', ', $report['settings_keys'])));
        $this->table(['Preserved table', 'Rows'], collect($report['preserved'])->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->warn('Take a verified database backup before running the removal migration. Dropped loyalty data cannot be restored by rollback.');

        return self::SUCCESS;
    }
}
