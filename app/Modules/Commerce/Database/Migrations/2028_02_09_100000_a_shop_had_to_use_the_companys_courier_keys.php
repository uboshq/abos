<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gap 80 — a shop with its own merchant account at a courier keeps its own keys ([[ShopCourierKey]]); the company's
 * account (commerce_couriers) stays the one row per courier (its COD method, hook address and on/off). Keys only in an
 * encrypted column. FK names unique across the database (cmsck_). No ->after().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_shop_courier_keys')) {
            Schema::create('commerce_shop_courier_keys', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsck_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsck_sf_fk')->cascadeOnDelete();
                $table->foreignId('courier_id')->constrained('commerce_couriers', 'id', 'cmsck_cr_fk')->cascadeOnDelete();
                $table->text('credentials');
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmsck_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['storefront_id', 'courier_id'], 'cmsck_uq');
                $table->index(['company_id', 'courier_id'], 'cmsck_co_cr_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_shop_courier_keys');
    }
};
