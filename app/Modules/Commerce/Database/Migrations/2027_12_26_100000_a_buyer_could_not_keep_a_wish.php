<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D5ঝ (26 Dec 2026) — পছন্দের তালিকা: লগইন করা ক্রেতা দোকানের পণ্য রাখেন; মজুদ ফিরলে একবার SMS ([[Wishlists]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_wishlist_items')) {
            Schema::create('commerce_wishlist_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmwish_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmwish_sf_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmwish_cu_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmwish_pr_fk')->cascadeOnDelete();
                /* ⓘ মজুদ ফিরলে জানানো — ক্রেতা বন্ধ করতে পারেন */
                $table->boolean('notify')->default(true);
                /* ⓘ শেষ দেখায় মজুদ ছিল না — ফিরলে একবার জানিয়ে আবার false */
                $table->boolean('was_out')->default(false);
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();

                $table->unique(['storefront_id', 'customer_id', 'product_id'], 'cmwish_one_uq');
                $table->index(['company_id', 'notify'], 'cmwish_notify_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_wishlist_items');
    }
};
