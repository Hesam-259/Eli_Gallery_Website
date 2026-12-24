<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Test transaction isolation markers.
        if (! Schema::hasColumn('coupon_usages', 'is_test')) {
            Schema::table('coupon_usages', function (Blueprint $table) {
                $table->boolean('is_test')->default(false)->index();
            });
        }
        if (! Schema::hasColumn('gift_card_transactions', 'is_test')) {
            Schema::table('gift_card_transactions', function (Blueprint $table) {
                $table->boolean('is_test')->default(false)->index();
            });
        }

        // Idempotent refund ledger: one refund record per order and type.
        if (! Schema::hasTable('order_refunds')) {
            Schema::create('order_refunds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained()->cascadeOnDelete();
                $table->string('type', 30); // test | real_payment | gift_card | store_credit | loyalty
                $table->unsignedBigInteger('amount')->default(0);
                $table->string('status', 20)->default('completed');
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->timestamps();
                $table->unique(['order_id', 'type']);
            });
        }

        // Recipient-level campaign tracking and honest delivery states.
        if (! Schema::hasTable('campaign_recipients')) {
            Schema::create('campaign_recipients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('recipient_key', 190);
                $table->string('name')->nullable();
                $table->string('mobile', 20)->nullable();
                $table->string('email')->nullable();
                $table->string('unsubscribe_token', 64)->nullable();
                $table->string('channel', 20);
                $table->string('status', 20)->default('pending'); // pending | sent | accepted | logged | failed
                $table->string('error', 255)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
                $table->unique(['campaign_id', 'recipient_key']);
                $table->index(['campaign_id', 'status']);
            });
        }

        if (! Schema::hasColumn('campaigns', 'failed_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->unsignedInteger('failed_count')->default(0);
            });
        }
        if (! Schema::hasColumn('campaigns', 'logged_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->unsignedInteger('logged_count')->default(0);
            });
        }

        // Explicit marketing consent for SMS campaigns (default: no consent).
        if (! Schema::hasColumn('customer_profiles', 'marketing_opt_in')) {
            Schema::table('customer_profiles', function (Blueprint $table) {
                $table->boolean('marketing_opt_in')->default(false);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('order_refunds');
        if (Schema::hasColumn('campaigns', 'failed_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->dropColumn('failed_count');
            });
        }
        if (Schema::hasColumn('campaigns', 'logged_count')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->dropColumn('logged_count');
            });
        }
        if (Schema::hasColumn('coupon_usages', 'is_test')) {
            Schema::table('coupon_usages', function (Blueprint $table) {
                $table->dropIndex(['is_test']);
                $table->dropColumn('is_test');
            });
        }
        if (Schema::hasColumn('gift_card_transactions', 'is_test')) {
            Schema::table('gift_card_transactions', function (Blueprint $table) {
                $table->dropIndex(['is_test']);
                $table->dropColumn('is_test');
            });
        }
        if (Schema::hasColumn('customer_profiles', 'marketing_opt_in')) {
            Schema::table('customer_profiles', function (Blueprint $table) {
                $table->dropColumn('marketing_opt_in');
            });
        }
    }
};
