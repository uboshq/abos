<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D5গ (23 Dec 2026) — B2B দোকান: প্রাতিষ্ঠানিক ক্রেতার (দলের ধরন B2B) পাইকারি দাম, বাকিতে অর্ডার, ক্রেতার PO নম্বর, সর্বনিম্ন অর্ডার।
 * ⓘ কোনো কোম্পানির সুইচ বা ডেটা লেখা হয় না — সব দোকানে শুরুতে বন্ধ (trade_open = false)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'trade_open')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('trade_open')->default(false)->after('show_sold_out');
                $table->foreignId('trade_price_list_id')->nullable()->after('trade_open')->constrained('mdm_price_lists')->nullOnDelete();
                $table->decimal('trade_min_order', 18, 4)->default(0)->after('trade_price_list_id');
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'buyer_ref')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->string('buyer_ref', 60)->nullable()->after('pay_mode');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropColumn('buyer_ref');
        });

        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trade_price_list_id');
            $table->dropColumn(['trade_open', 'trade_min_order']);
        });
    }
};
