<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E6 (5 Jan 2028) — ফেলে যাওয়া কার্টের মনে করানো ছিল এক ছাঁচের (দিনে একবার, দুইবার); এখন দোকানের নিজের ধাপ ([[CartReminders]])।
 *
 * ⓘ `cart_steps` — প্রতিটা ধাপ আগেরটার কত ঘণ্টা পরে ([1, 24, 72]); ফাঁকা = আগের নিয়ম।
 * ⛔ `cart_coupon` — শেষ ধাপে পাঠানো কুপন, কেবল Promotion-এর আগে থেকে সই-করা চালু কুপন থেকে বাছা; ডিফল্ট ফাঁকা (বন্ধ)।
 * ⓘ কার্ট আর অর্ডারে `coupon_code` — কোন কোড পাঠানো হয়েছিল; বিলে খাটানো Sales-এর নিজের কুপন-পথে, এখানে কোনো ছাড় নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'cart_steps')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->json('cart_steps')->nullable();
                $table->string('cart_coupon', 40)->nullable();
            });
        }

        if (! Schema::hasColumn('commerce_carts', 'coupon_code')) {
            Schema::table('commerce_carts', function (Blueprint $table) {
                $table->string('coupon_code', 40)->nullable();
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'coupon_code')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->string('coupon_code', 40)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropColumn('coupon_code');
        });

        Schema::table('commerce_carts', function (Blueprint $table) {
            $table->dropColumn('coupon_code');
        });

        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropColumn(['cart_steps', 'cart_coupon']);
        });
    }
};
