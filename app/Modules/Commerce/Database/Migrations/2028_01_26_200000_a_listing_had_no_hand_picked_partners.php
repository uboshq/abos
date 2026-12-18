<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩৯ — দোকানের এক পণ্যের পাশে কর্মীর বাছা "এগুলোও দেখুন" (Magento related/up-sell), পণ্যের id-র তালিকা ([[RelatedPicks]])।
 * ⓘ খালি = কিছু নয় (ডিফল্ট); ⛔ মাইগ্রেশন কোনো সারিতে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefront_products', 'related')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->json('related')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefront_products', 'related')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->dropColumn('related');
            });
        }
    }
};
