<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৫১ — দোকানে দিনে সর্বোচ্চ কয়টা অর্ডার (ছোট দোকান/হোম কিচেনের সামর্থ্য; Shopify order limit অ্যাপ, WooCommerce max orders)।
 * ⓘ খালি = সীমা নেই। ⛔ ->after() নয় — লাইভে কলামের ক্রম ধরে মাইগ্রেশন আটকায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'max_orders_per_day')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->unsignedInteger('max_orders_per_day')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'max_orders_per_day')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('max_orders_per_day');
            });
        }
    }
};
