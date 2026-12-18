<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ১৩ — একটা প্রতিষ্ঠানের নিজের ক্যাটালগ (Shopify Plus B2B "catalogs"-এর মতো):
 * দোকানের B2B ক্রেতাদের মধ্যে কোনো একজন গ্রাহকের নিজের দামের তালিকা (না থাকলে দোকানের পাইকারি তালিকা), আর চাইলে কেবল বাছা পণ্যগুলোই।
 * ⓘ দাম তালিকা বিক্রয়ের নিজের (দাম বদলায় সেখানেই); এখানে শুধু "কোন প্রতিষ্ঠান কোন তালিকা আর কোন পণ্য দেখে" ([[TradeCatalogs]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_trade_catalogs')) {
            Schema::create('commerce_trade_catalogs', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmtc_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmtc_sf_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmtc_cu_fk')->cascadeOnDelete();
                /* ⓘ খালি = দোকানের পাইকারি তালিকা */
                $table->foreignId('price_list_id')->nullable()->constrained('mdm_price_lists', 'id', 'cmtc_pl_fk')->nullOnDelete();
                /* ⓘ চালু = কেবল নিচের পণ্যগুলো দেখে আর কেনে; বন্ধ = দোকানের সব পণ্য */
                $table->boolean('only_listed')->default(false);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmtc_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['storefront_id', 'customer_id'], 'cmtc_sf_cu_uq');
            });
        }

        if (! Schema::hasTable('commerce_trade_catalog_items')) {
            Schema::create('commerce_trade_catalog_items', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmti_co_fk')->cascadeOnDelete();
                $table->foreignId('trade_catalog_id')->constrained('commerce_trade_catalogs', 'id', 'cmti_tc_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmti_pr_fk')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['trade_catalog_id', 'product_id'], 'cmti_tc_pr_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_trade_catalog_items');
        Schema::dropIfExists('commerce_trade_catalogs');
    }
};
