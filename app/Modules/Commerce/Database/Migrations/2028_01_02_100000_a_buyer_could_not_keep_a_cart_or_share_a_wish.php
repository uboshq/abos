<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E5 (2 Jan 2028) — ক্রেতা কার্ট নাম দিয়ে রাখতে পারতেন না, আর পছন্দের তালিকা কাউকে দেখাতে পারতেন না।
 *
 *  - commerce_saved_carts: লগইন করা ক্রেতার নাম-দেওয়া কার্ট (পণ্য আর পরিমাণ; দাম নয় — খোলার সময়ের দাম) ([[SavedCarts]])।
 *  - commerce_wishlist_shares: পছন্দের তালিকার পড়ার-লিংক, ৪০ অক্ষরের টোকেন; ক্রেতাপিছু দোকানে একটা ([[WishlistShares]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_saved_carts')) {
            Schema::create('commerce_saved_carts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsc_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsc_sf_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmsc_cu_fk')->cascadeOnDelete();
                $table->string('name', 60);
                $table->json('lines');
                $table->timestamps();

                $table->unique(['storefront_id', 'customer_id', 'name'], 'cmsc_name_uq');
            });
        }

        if (! Schema::hasTable('commerce_wishlist_shares')) {
            Schema::create('commerce_wishlist_shares', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmws_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmws_sf_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmws_cu_fk')->cascadeOnDelete();
                $table->string('token', 40)->unique('cmws_token_uq');
                $table->timestamps();

                $table->unique(['storefront_id', 'customer_id'], 'cmws_buyer_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_wishlist_shares');
        Schema::dropIfExists('commerce_saved_carts');
    }
};
