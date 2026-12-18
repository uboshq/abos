<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৪৭ — পছন্দের তালিকার পণ্যের দাম নতুন করে কমলে ক্রেতাকে SMS (Magento product price alert, BigCommerce/Shopify price-drop)।
 * ⓘ low_price = এ পর্যন্ত দেখা সবচেয়ে কম দেখানো দাম; খালি = এখনো দেখা হয়নি (প্রথম দেখায় কেবল লেখা, খবর নয়)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_wishlist_items', 'low_price')) {
            Schema::table('commerce_wishlist_items', function (Blueprint $table) {
                $table->decimal('low_price', 18, 4)->nullable();
                $table->timestamp('price_alerted_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_wishlist_items', 'low_price')) {
            Schema::table('commerce_wishlist_items', function (Blueprint $table) {
                $table->dropColumn(['low_price', 'price_alerted_at']);
            });
        }
    }
};
