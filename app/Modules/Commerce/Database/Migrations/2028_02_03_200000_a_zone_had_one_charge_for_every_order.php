<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৫৬ — জোনের চার্জের ধাপ মালের অঙ্ক ধরে (Shopify/BigCommerce rate table): "এত টাকার মাল থেকে চার্জ এত"।
 * ⛔ ধাপের চার্জ জোনের মূল চার্জের কম নয় — কম মানে ছাড়, আর ছাড় সইয়ে (ফ্রি ডেলিভারির নিয়ম, [[FreeDelivery]])।
 * ⓘ ওজনের ধাপ নয় — পণ্যে ওজনের ঘর নেই। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_zone_rates')) {
            Schema::create('commerce_zone_rates', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmzr_co_fk')->cascadeOnDelete();
                $table->foreignId('zone_id')->constrained('commerce_delivery_zones', 'id', 'cmzr_zn_fk')->cascadeOnDelete();
                $table->decimal('goods_from', 18, 4);
                $table->decimal('charge', 18, 4);
                $table->timestamps();

                $table->unique(['zone_id', 'goods_from'], 'cmzr_one_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_zone_rates');
    }
};
