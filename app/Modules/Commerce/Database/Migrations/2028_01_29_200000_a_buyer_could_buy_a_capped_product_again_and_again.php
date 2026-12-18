<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৪৫ — দোকানের পণ্যে ক্রেতাপিছু মোট সীমা, সব অর্ডার মিলিয়ে (Shopify Plus "purchase limits", Magento "max qty per customer")।
 * ⓘ খালি = সীমা নেই (ডিফল্ট); ⛔ মাইগ্রেশন কোনো পণ্যে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefront_products', 'max_per_buyer')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->decimal('max_per_buyer', 18, 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefront_products', 'max_per_buyer')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->dropColumn('max_per_buyer');
            });
        }
    }
};
