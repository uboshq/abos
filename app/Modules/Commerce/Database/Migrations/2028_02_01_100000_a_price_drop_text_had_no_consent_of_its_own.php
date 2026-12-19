<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রিভিউ (abos-64, গ্যাপ ৪৭) — দাম কমার SMS বিপণন: দোকানপিছু সুইচ (ডিফল্ট বন্ধ) আর ক্রেতার আলাদা সম্মতি।
 * ⓘ price_alert_ok খালি = জানা নেই = পাঠানো নয়; "মজুদ ফিরলে জানান" (notify) এর সম্মতি নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'price_drop_sms')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('price_drop_sms')->default(false);
            });
        }

        if (! Schema::hasColumn('commerce_wishlist_items', 'price_alert_ok')) {
            Schema::table('commerce_wishlist_items', function (Blueprint $table) {
                $table->boolean('price_alert_ok')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_wishlist_items', 'price_alert_ok')) {
            Schema::table('commerce_wishlist_items', function (Blueprint $table) {
                $table->dropColumn('price_alert_ok');
            });
        }

        if (Schema::hasColumn('commerce_storefronts', 'price_drop_sms')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('price_drop_sms');
            });
        }
    }
};
