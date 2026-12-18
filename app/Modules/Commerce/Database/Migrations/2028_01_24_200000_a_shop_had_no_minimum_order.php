<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩৪ — সাধারণ ক্রেতার সর্বনিম্ন অর্ডার, দোকানপিছু (Magento "Minimum Order Amount")।
 * ⓘ 0 = কোনো সীমা নেই (ডিফল্ট); ⛔ মাইগ্রেশন কোনো দোকানে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'min_order')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->decimal('min_order', 18, 4)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'min_order')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('min_order');
            });
        }
    }
};
