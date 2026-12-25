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
                $keep = $rows->first();
                $total = min(10, (int) $rows->sum('quantity'));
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

        // 2) Newsletter token stored as SHA-256 hash. Legacy plaintext token remains
        // readable for already-delivered unsubscribe links, and new tokens use token_hash.
        if (! Schema::hasColumn('newsletter_subscribers', 'token_hash')) {
            Schema::table('newsletter_subscribers', function (Blueprint $table) {
                $table->string('token_hash', 64)->nullable()->index();
            });
            DB::table('newsletter_subscribers')
                ->whereNotNull('token')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        if ($row->token) {
                            DB::table('newsletter_subscribers')->where('id', $row->id)
                                ->update(['token_hash' => hash('sha256', (string) $row->token)]);
                        }
                    }
                });
        }

        // 3) Campaign suppressed counter (consent or subscription revoked before send).
        if (! Schema::hasColumn('campaigns', 'suppressed_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->unsignedInteger('suppressed_count')->default(0);
            });
        }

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
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->where('slug', 'reports.export')->delete();
        }
    }
};
