<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ভ্যাটসহ দাম (CO-র সিদ্ধান্ত, মালিকের দেওয়া মান-যাচাইয়ের ওকে): বিক্রির ভ্যাট চালু থাকলে দোকান দাম দেখায় ভ্যাটসহ, আর বিলের মোট
 * হুবহু দেখানো দাম × পরিমাণ ([[ShopShelf]], [[OnlineOrders::place()]])। ⓘ পাইকারি (B2B) দোকান চাইলে ভ্যাট ছাড়া দেখাতে পারে — ডিফল্ট ভ্যাটসহ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'prices_ex_vat')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('prices_ex_vat')->default(false);
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropColumn('prices_ex_vat');
        });
    }
};
