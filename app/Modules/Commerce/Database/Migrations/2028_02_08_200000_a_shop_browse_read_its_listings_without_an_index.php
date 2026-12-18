<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gap 79 — the shop and its browse page read "this shop's published products" on every visit; one covering index
 * (storefront, published, product) answers it from the index alone. Name unique across the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commerce_storefront_products') && ! Schema::hasIndex('commerce_storefront_products', 'cmsp_sf_pub_ix')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->index(['storefront_id', 'published', 'product_id'], 'cmsp_sf_pub_ix');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('commerce_storefront_products') && Schema::hasIndex('commerce_storefront_products', 'cmsp_sf_pub_ix')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->dropIndex('cmsp_sf_pub_ix');
            });
        }
    }
};
