<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D5ছ (25 Dec 2026) — রেফারাল/অ্যাফিলিয়েট: ক্রেতার নিজের লিংক, নতুন ক্রেতা এলে গ্রাহকের `referred_by_id`,
 *    প্রথম অর্ডার পৌঁছে ফেরতের দিন পেরোলে যিনি আনলেন তাঁর নামে স্টোর ক্রেডিট ([[Referrals]])।
 * ⓘ সব দোকানে শুরুতে বন্ধ — কোনো কোম্পানির ডেটা লেখা হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'referral_on')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('referral_on')->default(false)->after('trade_min_order');
                $table->decimal('referral_reward', 18, 4)->default(0)->after('referral_on');
                $table->decimal('referral_percent', 5, 2)->default(0)->after('referral_reward');
                $table->decimal('referral_min_order', 18, 4)->default(0)->after('referral_percent');
            });
        }

        if (! Schema::hasTable('commerce_referral_codes')) {
            Schema::create('commerce_referral_codes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmrc_co_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmrc_cu_fk')->cascadeOnDelete();
                $table->string('code', 12);
                $table->timestamps();

                $table->unique('code', 'cmrc_code_uq');
                $table->unique(['company_id', 'customer_id'], 'cmrc_one_uq');
            });
        }

        if (! Schema::hasTable('commerce_referrals')) {
            Schema::create('commerce_referrals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmref_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmref_sf_fk')->cascadeOnDelete();
                $table->foreignId('referrer_id')->constrained('customers', 'id', 'cmref_rr_fk')->restrictOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmref_cu_fk')->restrictOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmref_or_fk')->restrictOnDelete();
                /* ⓘ pending, rewarded, void */
                $table->string('status', 10)->default('pending');
                $table->decimal('amount', 18, 4)->nullable();
                $table->unsignedBigInteger('gift_card_id')->nullable();
                $table->unsignedBigInteger('invoice_id')->nullable();
                $table->string('reason', 40)->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'customer_id'], 'cmref_once_uq');
                $table->index(['status'], 'cmref_status_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_referrals');
        Schema::dropIfExists('commerce_referral_codes');

        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropColumn(['referral_on', 'referral_reward', 'referral_percent', 'referral_min_order']);
        });
    }
};
