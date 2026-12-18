<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6ঘ (28 Dec 2026) — Daraz, Shopify, WooCommerce-এর সাথে জোড়া ([[Marketplaces]]):
 *    অর্ডার ভেতরে আসে (Shopify/Woo-র webhook, Daraz-এ টেনে), মজুদ আর দাম বাইরে যায়।
 * ⓘ প্রতিটা জোড়া ABOS-এর একটা দোকানের — দাম আর মজুদ সেই দোকানের তাকের (এক ইঞ্জিন); বিল যায় জোড়ার নিজের গ্রাহকে (যেমন "Daraz") — টাকা ওরাই তোলে আর দেয়।
 * ⛔ চাবি কেবল encrypted ঘরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_marketplace_links')) {
            Schema::create('commerce_marketplace_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmmk_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmmk_sf_fk')->restrictOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmmk_cu_fk')->restrictOnDelete();
                /* ⓘ daraz, shopify, woocommerce */
                $table->string('kind', 12);
                $table->string('name', 80);
                $table->text('credentials');
                /* ⓘ webhook-এর ঠিকানার গোপন অংশ */
                $table->char('hook_token', 40);
                $table->boolean('is_active')->default(true);
                $table->boolean('push_stock')->default(true);
                $table->timestamp('pulled_until')->nullable();
                $table->timestamp('last_push_at')->nullable();
                $table->string('last_error', 255)->nullable();
                $table->timestamps();

                $table->unique('hook_token', 'cmmk_hook_uq');
            });
        }

        if (! Schema::hasTable('commerce_marketplace_orders')) {
            Schema::create('commerce_marketplace_orders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmmo_co_fk')->cascadeOnDelete();
                $table->foreignId('link_id')->constrained('commerce_marketplace_links', 'id', 'cmmo_ln_fk')->cascadeOnDelete();
                $table->string('external_id', 64);
                $table->foreignId('online_order_id')->nullable()->constrained('commerce_orders', 'id', 'cmmo_or_fk')->nullOnDelete();
                /* ⓘ imported, refused */
                $table->string('status', 10);
                $table->string('reason', 255)->nullable();
                $table->json('lines')->nullable();
                $table->timestamps();

                $table->unique(['link_id', 'external_id'], 'cmmo_once_uq');
                $table->index(['company_id', 'status'], 'cmmo_status_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_marketplace_orders');
        Schema::dropIfExists('commerce_marketplace_links');
    }
};
