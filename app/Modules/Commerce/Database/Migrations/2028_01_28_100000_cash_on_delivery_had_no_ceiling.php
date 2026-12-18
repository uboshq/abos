<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৪১ — ক্যাশ অন ডেলিভারির সর্বোচ্চ অঙ্ক, দোকানপিছু (Shopify payment customizations, কুরিয়ারের COD সীমা)।
 * ⓘ 0 = সীমা নেই (ডিফল্ট); ⛔ মাইগ্রেশন কোনো দোকানে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'cod_max')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->decimal('cod_max', 18, 4)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'cod_max')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('cod_max');
            });
        }
    }
};
