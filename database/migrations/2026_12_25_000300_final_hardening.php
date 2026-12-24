<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Database-enforced idempotency for the immutable loyalty ledger and link
        // compensating reversals to the original transaction they cancel.
        if (! Schema::hasColumn('loyalty_transactions', 'idempotency_key')) {
            Schema::table('loyalty_transactions', function (Blueprint $table) {
                $table->string('idempotency_key', 150)->nullable()->unique();
            });
        }
        if (! Schema::hasColumn('loyalty_transactions', 'reversal_of_id')) {
            Schema::table('loyalty_transactions', function (Blueprint $table) {
                $table->unsignedBigInteger('reversal_of_id')->nullable()->index();
            });
        }

        // Return lifecycle: remember the order status before approval, and allow
        // only one active (pending/approved) return per order via a nullable unique key.
        if (! Schema::hasColumn('return_requests', 'order_status_before')) {
            Schema::table('return_requests', function (Blueprint $table) {
                $table->string('order_status_before', 30)->nullable();
            });
        }
        if (! Schema::hasColumn('return_requests', 'active_lock')) {
            Schema::table('return_requests', function (Blueprint $table) {
                $table->boolean('active_lock')->nullable();
                // MySQL may bind the order_id foreign key to the composite unique index.
                // Keep a dedicated index so the unique index can be dropped on rollback.
                $table->index('order_id', 'return_requests_order_id_index');
                $table->unique(['order_id', 'active_lock']);
            });
        }

        // Campaign worker claims, leases and attempt tracking.
        if (! Schema::hasColumn('campaign_recipients', 'attempts')) {
            Schema::table('campaign_recipients', function (Blueprint $table) {
                $table->unsignedInteger('attempts')->default(0);
            });
        }
        if (! Schema::hasColumn('campaign_recipients', 'claimed_at')) {
            Schema::table('campaign_recipients', function (Blueprint $table) {
                $table->timestamp('claimed_at')->nullable();
                $table->string('claimed_by', 100)->nullable();
            });
        }
        if (! Schema::hasColumn('campaigns', 'uncertain_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->unsignedInteger('uncertain_count')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('campaigns', 'uncertain_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->dropColumn('uncertain_count');
            });
        }
        if (Schema::hasColumn('campaign_recipients', 'claimed_at')) {
            Schema::table('campaign_recipients', function (Blueprint $table) {
                $table->dropColumn(['claimed_at', 'claimed_by']);
            });
        }
        if (Schema::hasColumn('campaign_recipients', 'attempts')) {
            Schema::table('campaign_recipients', function (Blueprint $table) {
                $table->dropColumn('attempts');
            });
        }
        if (Schema::hasColumn('return_requests', 'active_lock')) {
            Schema::table('return_requests', function (Blueprint $table) {
                $table->dropUnique(['order_id', 'active_lock']);
                $table->dropColumn('active_lock');
            });
        }
        if (Schema::hasColumn('return_requests', 'order_status_before')) {
            Schema::table('return_requests', function (Blueprint $table) {
                $table->dropColumn('order_status_before');
            });
        }
        if (Schema::hasColumn('loyalty_transactions', 'reversal_of_id')) {
            Schema::table('loyalty_transactions', function (Blueprint $table) {
                $table->dropIndex(['reversal_of_id']);
                $table->dropColumn('reversal_of_id');
            });
        }
        if (Schema::hasColumn('loyalty_transactions', 'idempotency_key')) {
            Schema::table('loyalty_transactions', function (Blueprint $table) {
                $table->dropUnique(['idempotency_key']);
                $table->dropColumn('idempotency_key');
            });
        }
    }
};
