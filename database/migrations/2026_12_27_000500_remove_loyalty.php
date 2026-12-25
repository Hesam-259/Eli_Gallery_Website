<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v1.0.3: remove the loyalty/referral subsystem completely.
 *
 * Forward-only removal. Historical order totals, items, payments and inventory
 * are never recalculated. Dropped loyalty rows are not recoverable by down();
 * restore from a verified database backup if needed. down() only recreates the
 * empty v1.0.2 schema for development rollback tests.
 */
return new class extends Migration
{
    private const LOYALTY_TABLES = [
        'loyalty_allocations',
        'loyalty_lots',
        'loyalty_transactions',
        'loyalty_accounts',
        'referrals',
        'loyalty_tiers',
    ];

    private const ORDER_COLUMNS = [
        'loyalty_discount',
        'loyalty_points_redeemed',
        'loyalty_points_earned',
    ];

    /**
     * Read-only structural preflight for the SQLite table rebuild. A custom
     * column, index or trigger would be silently lost by the rebuild, so the
     * migration stops instead of destroying unknown schema objects.
     */
    private function preflightProfileSchema(): void
    {
        if (! Schema::hasTable('customer_profiles')) {
            return;
        }

        $expected = ['id', 'user_id', 'first_name', 'last_name', 'national_code', 'birth_date', 'gender', 'preferences', 'marketing_opt_in', 'created_at', 'updated_at', 'referral_code', 'referred_by'];
        $extraColumns = array_values(array_diff(Schema::getColumnListing('customer_profiles'), $expected));
        if ($extraColumns !== []) {
            throw new RuntimeException('Loyalty removal stopped: customer_profiles has unexpected custom columns ('.implode(', ', $extraColumns).'). Back up the database and review these columns before upgrading.');
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        $triggers = DB::select("SELECT name FROM sqlite_master WHERE type = 'trigger' AND tbl_name = 'customer_profiles'");
        if ($triggers !== []) {
            throw new RuntimeException('Loyalty removal stopped: customer_profiles has custom SQLite triggers ('.implode(', ', array_map(fn ($t) => $t->name, $triggers)).') that would be lost in the table rebuild. Back up and migrate the triggers manually.');
        }

        $allowedIndexes = ['customer_profiles_user_id_unique', 'customer_profiles_referral_code_unique', 'primary'];
        foreach (Schema::getIndexes('customer_profiles') as $index) {
            $name = (string) ($index['name'] ?? '');
            $origin = $index['origin'] ?? null;
            if ($name !== '' && ! in_array($name, $allowedIndexes, true) && $origin !== 'u' && $origin !== 'pk') {
                throw new RuntimeException('Loyalty removal stopped: customer_profiles has a custom index ('.$name.') that would be lost in the SQLite table rebuild. Back up and review it before upgrading.');
            }
        }
    }

    public function up(): void
    {
        $this->preflightProfileSchema();

        // Drop child tables before parents so MySQL foreign keys stay valid.
        Schema::disableForeignKeyConstraints();
        try {
            foreach (self::LOYALTY_TABLES as $table) {
                if (Schema::hasTable($table)) {
                    Schema::dropIfExists($table);
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        if (Schema::hasTable('settings')) {
            DB::table('settings')->where(function ($q) {
                $q->where('key', 'like', 'loyalty_%')
                    ->orWhere('key', 'like', 'referral_%');
            })->delete();
        }

        if (Schema::hasTable('orders')) {
            $columns = array_values(array_filter(self::ORDER_COLUMNS, fn ($column) => Schema::hasColumn('orders', $column)));
            if ($columns !== []) {
                Schema::table('orders', function (Blueprint $table) use ($columns) {
                    $table->dropColumn($columns);
                });
            }
        }

        if (Schema::hasTable('customer_profiles')) {
            $driver = DB::connection()->getDriverName();
            if ($driver === 'sqlite') {
                // SQLite cannot drop a column referenced by a unique index or
                // foreign key in place; rebuild the table and copy preserved data.
                $copy = array_values(array_filter(
                    ['id', 'user_id', 'first_name', 'last_name', 'national_code', 'birth_date', 'gender', 'preferences', 'marketing_opt_in', 'created_at', 'updated_at'],
                    fn ($column) => Schema::hasColumn('customer_profiles', $column)
                ));
                Schema::dropIfExists('customer_profiles_v103');
                Schema::create('customer_profiles_v103', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                    $table->string('first_name')->nullable();
                    $table->string('last_name')->nullable();
                    $table->string('national_code', 10)->nullable();
                    $table->date('birth_date')->nullable();
                    $table->string('gender', 10)->nullable();
                    $table->json('preferences')->nullable();
                    $table->boolean('marketing_opt_in')->default(false);
                    $table->timestamps();
                });
                $cols = implode(', ', array_map(fn ($c) => '"'.$c.'"', $copy));
                DB::statement('INSERT INTO "customer_profiles_v103" ('.$cols.') SELECT '.$cols.' FROM "customer_profiles"');
                Schema::drop('customer_profiles');
                Schema::rename('customer_profiles_v103', 'customer_profiles');
                Schema::table('customer_profiles', function (Blueprint $table) {
                    $table->unique('user_id');
                });
            } else {
                foreach (Schema::getIndexes('customer_profiles') as $index) {
                    if (($index['name'] ?? '') === 'customer_profiles_referral_code_unique'
                        || (($index['columns'] ?? []) === ['referral_code'])) {
                        Schema::table('customer_profiles', function (Blueprint $table) use ($index) {
                            $table->dropUnique($index['name']);
                        });
                    }
                }
                foreach (Schema::getForeignKeys('customer_profiles') as $foreign) {
                    if (($foreign['columns'] ?? []) === ['referred_by']) {
                        Schema::table('customer_profiles', function (Blueprint $table) {
                            $table->dropForeign(['referred_by']);
                        });
                    }
                }
                $columns = array_values(array_filter(
                    ['referral_code', 'referred_by'],
                    fn ($column) => Schema::hasColumn('customer_profiles', $column)
                ));
                if ($columns !== []) {
                    Schema::table('customer_profiles', function (Blueprint $table) use ($columns) {
                        $table->dropColumn($columns);
                    });
                }
            }
        }
    }

    /**
     * Schema-only rollback. Deleted loyalty rows are NOT restored; use a real
     * backup for data recovery. This exists so migrate:rollback and re-migrate
     * can be verified on test databases.
     */
    public function down(): void
    {
        if (Schema::hasTable('customer_profiles')) {
            if (! Schema::hasColumn('customer_profiles', 'referral_code')) {
                Schema::table('customer_profiles', function (Blueprint $table) {
                    $table->string('referral_code', 20)->nullable()->unique()->after('gender');
                });
            }
            if (! Schema::hasColumn('customer_profiles', 'referred_by')) {
                Schema::table('customer_profiles', function (Blueprint $table) {
                    $table->foreignId('referred_by')->nullable()->after('referral_code')->constrained('users')->nullOnDelete();
                });
            }
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasColumn('orders', 'loyalty_discount')) {
                    $table->unsignedBigInteger('loyalty_discount')->default(0)->after('shipping_cost');
                }
                if (! Schema::hasColumn('orders', 'loyalty_points_redeemed')) {
                    $table->integer('loyalty_points_redeemed')->default(0)->after('coupon_code');
                }
                if (! Schema::hasColumn('orders', 'loyalty_points_earned')) {
                    $table->integer('loyalty_points_earned')->default(0)->after('loyalty_points_redeemed');
                }
            });
        }

        if (! Schema::hasTable('loyalty_tiers')) {
            Schema::create('loyalty_tiers', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->unsignedInteger('min_points')->default(0);
                $table->decimal('earning_multiplier', 4, 2)->default(1);
                $table->unsignedTinyInteger('discount_percent')->default(0);
                $table->string('perks')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('loyalty_accounts')) {
            Schema::create('loyalty_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->integer('points_balance')->default(0);
                $table->integer('lifetime_points')->default(0);
                $table->string('tier_slug', 30)->default('standard');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('loyalty_transactions')) {
            Schema::create('loyalty_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loyalty_account_id')->constrained()->cascadeOnDelete();
                $table->integer('points');
                $table->string('type', 20);
                $table->string('reason', 255);
                $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
                $table->boolean('is_test')->default(false)->index();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->unsignedBigInteger('reversal_of_id')->nullable();
                $table->index(['loyalty_account_id', 'created_at']);
                $table->index('reversal_of_id');
            });
        }

        if (! Schema::hasTable('loyalty_lots')) {
            Schema::create('loyalty_lots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loyalty_account_id')->constrained()->cascadeOnDelete();
                $table->foreignId('source_transaction_id')->unique()->constrained('loyalty_transactions')->cascadeOnDelete();
                $table->boolean('is_test')->default(false)->index();
                $table->unsignedInteger('points_original')->default(0);
                $table->unsignedInteger('points_remaining')->default(0);
                $table->unsignedInteger('points_expired')->default(0);
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('reversed_at')->nullable();
                $table->timestamp('expired_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['loyalty_account_id', 'is_test', 'expires_at'], 'loyalty_lots_account_expiry_index');
            });
        }

        if (! Schema::hasTable('loyalty_allocations')) {
            Schema::create('loyalty_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loyalty_transaction_id')->constrained()->cascadeOnDelete();
                $table->foreignId('loyalty_lot_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('points');
                $table->timestamp('created_at')->nullable();
                $table->unique(['loyalty_transaction_id', 'loyalty_lot_id'], 'loyalty_allocations_txn_lot_unique');
            });
        }

        if (! Schema::hasTable('referrals')) {
            Schema::create('referrals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('referee_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('code', 20);
                $table->string('status', 20)->default('pending');
                $table->integer('reward_points')->default(0);
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
    }
};
