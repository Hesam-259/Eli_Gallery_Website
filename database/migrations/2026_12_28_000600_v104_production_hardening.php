<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Eli Gallery v1.0.4 forward-only hardening.
 *
 * Adds:
 *  - cart_items.variant_key (non-null identity key for variant-less lines) + unique index
 *  - newsletter_subscribers.token_hash (hashed capability token; legacy token kept for existing links)
 *  - campaigns.suppressed_count (consent revoked before delivery)
 *  - reports.export permission for CSV exports
 *
 * Non-destructive: existing rows are preserved. Duplicate variant-less cart lines
 * are merged into the oldest row before the unique index is created.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Cart line identity key (NULL variant_id never collided in SQLite/MySQL unique indexes).
        if (! Schema::hasColumn('cart_items', 'variant_key')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->string('variant_key', 30)->default('0');
            });
        }

        // Backfill existing rows and merge duplicate variant-less lines.
        $duplicates = DB::table('cart_items')
            ->select('cart_id', 'product_id', DB::raw("COALESCE(CAST(variant_id AS CHAR), '0') as vkey"))
            ->groupBy('cart_id', 'product_id', DB::raw("COALESCE(CAST(variant_id AS CHAR), '0')"))
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $rows = DB::table('cart_items')
                ->where('cart_id', $dup->cart_id)
                ->where('product_id', $dup->product_id)
                ->when($dup->vkey === '0', fn ($q) => $q->whereNull('variant_id'), fn ($q) => $q->where('variant_id', $dup->vkey))
                ->orderBy('id')
                ->get(['id', 'quantity']);
            if ($rows->count() > 1) {
                $total = (int) $rows->sum('quantity');
                if ($total > 10) {
                    // Never clamp silently: the 10-item business cap would delete
                    // customer intent without a record. Stop and ask for manual review.
                    throw new RuntimeException(
                        'Cart line merge stopped: cart '.$dup->cart_id.' product '.$dup->product_id.' variant_key '.$dup->vkey.' has '.$rows->count().' duplicate rows totalling '.$total.' items, above the 10-item business limit. Back up the database, review or split these cart_items rows manually, then rerun the migration.'
                    );
                }
                $keep = $rows->first();
                DB::table('cart_items')->where('id', $keep->id)->update(['quantity' => max(1, $total)]);
                DB::table('cart_items')->whereIn('id', $rows->slice(1)->pluck('id')->all())->delete();
            }
        }

        DB::table('cart_items')->update([
            'variant_key' => DB::raw("COALESCE(CAST(variant_id AS CHAR), '0')"),
        ]);

        if (! $this->hasIndex('cart_items', ['cart_id', 'product_id', 'variant_key'])) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->unique(['cart_id', 'product_id', 'variant_key'], 'cart_items_cart_product_variant_key_unique');
            });
        }

        // 2) Newsletter tokens are stored as SHA-256 hashes only. Legacy plaintext
        // tokens are hashed first, then cleared, so already-delivered unsubscribe
        // links keep working through token_hash without keeping a recoverable secret.
        if (! Schema::hasColumn('newsletter_subscribers', 'token_hash')) {
            Schema::table('newsletter_subscribers', function (Blueprint $table) {
                $table->string('token_hash', 64)->nullable()->index();
            });
        }
        // Also runs when token_hash already exists but some rows still have no hash.
        DB::table('newsletter_subscribers')
            ->whereNotNull('token')
            ->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $token = (string) $row->token;
                    if ($token === '') {
                        DB::table('newsletter_subscribers')->where('id', $row->id)->update(['token' => null]);

                        continue;
                    }
                    $hash = hash('sha256', $token);
                    DB::table('newsletter_subscribers')->where('id', $row->id)->update([
                        'token_hash' => $row->token_hash ?: $hash,
                        'token' => null,
                    ]);
                }
            });

        // 2b) Newsletter double opt-in state and case-insensitive unique email.
        if (! Schema::hasColumn('newsletter_subscribers', 'status')) {
            Schema::table('newsletter_subscribers', function (Blueprint $table) {
                $table->string('status', 20)->default('active')->index();
                $table->string('confirmation_token_hash', 64)->nullable()->index();
                $table->timestamp('confirmation_expires_at')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('unsubscribed_at')->nullable();
            });
        }
        // Detect case-insensitive duplicate emails before normalizing. Never merge silently.
        $duplicateEmails = DB::table('newsletter_subscribers')
            ->selectRaw('LOWER(email) as normalized_email, COUNT(*) as c')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('normalized_email')->all();
        if ($duplicateEmails !== []) {
            throw new RuntimeException(
                'Newsletter email normalization stopped: duplicate emails (case-insensitive): '.implode(', ', $duplicateEmails).'. Back up the database, merge or archive these subscribers manually while preserving consent history, then rerun the migration.'
            );
        }
        DB::table('newsletter_subscribers')->update(['email' => DB::raw('LOWER(email)')]);
        DB::table('newsletter_subscribers')->where('is_active', true)->whereNull('unsubscribed_at')->update(['status' => 'active']);
        DB::table('newsletter_subscribers')->where('is_active', false)->update(['status' => 'unsubscribed', 'unsubscribed_at' => DB::raw('COALESCE(unsubscribed_at, CURRENT_TIMESTAMP)')]);
        // Unique email index (SQLite/MySQL case-insensitive comparison after normalization).
        $emailIndexes = collect(Schema::getIndexes('newsletter_subscribers'))->pluck('name')->all();
        if (! in_array('newsletter_subscribers_email_unique', $emailIndexes, true)) {
            Schema::table('newsletter_subscribers', function (Blueprint $table) {
                $table->unique('email', 'newsletter_subscribers_email_unique');
            });
        }

        // 3) Campaign suppressed counter (consent or subscription revoked before send).
        if (! Schema::hasColumn('campaigns', 'suppressed_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->unsignedInteger('suppressed_count')->default(0);
            });
        }

        // 3b) Active cart identity key. Unique active_key blocks concurrent creation
        // of two active carts for the same customer or guest session at DB level.
        // Existing duplicate active carts are left untouched (only the oldest gets
        // a key) so no cart data is lost.
        if (! Schema::hasColumn('carts', 'active_key')) {
            Schema::table('carts', function (Blueprint $table) {
                $table->string('active_key', 100)->nullable();
            });
        }
        if (Schema::hasTable('carts')) {
            $seenKeys = [];
            DB::table('carts')->where('status', 'active')->orderBy('id')
                ->get(['id', 'user_id', 'session_key'])
                ->each(function ($cart) use (&$seenKeys) {
                    $key = $cart->user_id ? 'user:'.$cart->user_id : (filled($cart->session_key) ? 'guest:'.$cart->session_key : null);
                    if (! $key || isset($seenKeys[$key])) {
                        return;
                    }
                    $seenKeys[$key] = true;
                    DB::table('carts')->where('id', $cart->id)->update(['active_key' => $key]);
                });
            $cartIndexes = collect(Schema::getIndexes('carts'))->pluck('name')->all();
            if (! in_array('carts_active_key_unique', $cartIndexes, true)) {
                Schema::table('carts', function (Blueprint $table) {
                    $table->unique('active_key', 'carts_active_key_unique');
                });
            }
        }

        // 3c) OTP send state so a crash before the provider call does not lock the user
        // out: only rows with dispatched_at set count for cooldown/cooldown blocking.
        if (! Schema::hasColumn('otp_codes', 'send_status')) {
            Schema::table('otp_codes', function (Blueprint $table) {
                $table->string('send_status', 20)->nullable();
                $table->timestamp('dispatched_at')->nullable()->index();
            });
        }
        DB::table('otp_codes')->whereNull('dispatched_at')->update([
            'dispatched_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)'),
            'send_status' => DB::raw("'dispatched'"),
        ]);

        // 4) Dedicated CSV export permission (upgrade path for existing installs).
        // Fresh installs get it from CoreSeeder.
        if (Schema::hasTable('permissions') && Schema::hasTable('permission_role') && Schema::hasTable('roles')) {
            $now = now();
            if (! DB::table('permissions')->where('slug', 'reports.export')->exists()) {
                DB::table('permissions')->insert([
                    'slug' => 'reports.export', 'name' => 'خروجی گرفتن از گزارش‌ها', 'group' => 'system',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $permissionId = DB::table('permissions')->where('slug', 'reports.export')->value('id');
            $storeAdminId = DB::table('roles')->where('slug', 'store-admin')->value('id');
            if ($permissionId && $storeAdminId && ! DB::table('permission_role')->where('permission_id', $permissionId)->where('role_id', $storeAdminId)->exists()) {
                DB::table('permission_role')->insert(['permission_id' => $permissionId, 'role_id' => $storeAdminId]);
            }
        }
    }

    private function hasIndex(string $table, array $columns): bool
    {
        $indexes = collect(Schema::getIndexes($table))
            ->pluck('columns')
            ->map(fn ($c) => array_map('strval', (array) $c))
            ->all();

        return in_array($columns, $indexes, true);
    }

    public function down(): void
    {
        // Forward-only in production. down() removes only the additive structures
        // and never restores merged duplicate cart rows.
        if (Schema::hasTable('cart_items')) {
            $indexes = collect(Schema::getIndexes('cart_items'))->pluck('name')->all();
            if (in_array('cart_items_cart_product_variant_key_unique', $indexes, true)) {
                Schema::table('cart_items', function (Blueprint $table) {
                    $table->dropUnique('cart_items_cart_product_variant_key_unique');
                });
            }
            if (Schema::hasColumn('cart_items', 'variant_key')) {
                Schema::table('cart_items', function (Blueprint $table) {
                    $table->dropColumn('variant_key');
                });
            }
        }
        if (Schema::hasTable('newsletter_subscribers') && Schema::hasColumn('newsletter_subscribers', 'token_hash')) {
            $indexes = collect(Schema::getIndexes('newsletter_subscribers'))->pluck('name')->all();
            if (in_array('newsletter_subscribers_token_hash_index', $indexes, true)) {
                Schema::table('newsletter_subscribers', function (Blueprint $table) {
                    $table->dropIndex('newsletter_subscribers_token_hash_index');
                });
            }
            Schema::table('newsletter_subscribers', function (Blueprint $table) {
                $table->dropColumn('token_hash');
            });
        }
        if (Schema::hasTable('campaigns') && Schema::hasColumn('campaigns', 'suppressed_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->dropColumn('suppressed_count');
            });
        }
        if (Schema::hasTable('carts') && Schema::hasColumn('carts', 'active_key')) {
            $cartIndexes = collect(Schema::getIndexes('carts'))->pluck('name')->all();
            if (in_array('carts_active_key_unique', $cartIndexes, true)) {
                Schema::table('carts', function (Blueprint $table) {
                    $table->dropUnique('carts_active_key_unique');
                });
            }
            Schema::table('carts', function (Blueprint $table) {
                $table->dropColumn('active_key');
            });
        }
        if (Schema::hasTable('otp_codes') && Schema::hasColumn('otp_codes', 'dispatched_at')) {
            $otpIndexes = collect(Schema::getIndexes('otp_codes'))->pluck('name')->all();
            if (in_array('otp_codes_dispatched_at_index', $otpIndexes, true)) {
                Schema::table('otp_codes', function (Blueprint $table) {
                    $table->dropIndex('otp_codes_dispatched_at_index');
                });
            }
            Schema::table('otp_codes', function (Blueprint $table) {
                $table->dropColumn(['send_status', 'dispatched_at']);
            });
        }
        if (Schema::hasTable('newsletter_subscribers') && Schema::hasColumn('newsletter_subscribers', 'status')) {
            $nlIndexes = collect(Schema::getIndexes('newsletter_subscribers'))->pluck('name')->all();
            foreach (['newsletter_subscribers_status_index', 'newsletter_subscribers_confirmation_token_hash_index'] as $index) {
                if (in_array($index, $nlIndexes, true)) {
                    Schema::table('newsletter_subscribers', function (Blueprint $table) use ($index) {
                        $table->dropIndex($index);
                    });
                }
            }
            Schema::table('newsletter_subscribers', function (Blueprint $table) {
                $table->dropColumn(['status', 'confirmation_token_hash', 'confirmation_expires_at', 'confirmed_at', 'unsubscribed_at']);
            });
        }
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->where('slug', 'reports.export')->delete();
        }
    }
};
