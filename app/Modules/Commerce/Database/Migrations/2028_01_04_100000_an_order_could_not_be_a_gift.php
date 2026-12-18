<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E7 (4 Jan 2028) — অর্ডার উপহার হতে পারত না; এখন "এটা উপহার" টিক, বার্তা আর মোড়ক ([[GiftOptions]])।
 * ⓘ মোড়কের নিজের দাম নেই — দোকানের বাছা একটা পণ্য, দাম দোকানের তালিকা থেকে; না বাছলে মোড়কের ঘরই দেখায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'gift_wrap_product_id')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->foreignId('gift_wrap_product_id')->nullable()->constrained('inv_products', 'id', 'cmsf_wrap_fk')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'is_gift')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->boolean('is_gift')->default(false);
                $table->string('gift_message', 250)->nullable();
                $table->boolean('gift_wrap')->default(false);
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropColumn(['is_gift', 'gift_message', 'gift_wrap']);
        });

        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropForeign('cmsf_wrap_fk');
            $table->dropColumn('gift_wrap_product_id');
        });
    }
};
