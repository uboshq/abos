<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩৭ — হোম ডেলিভারি কেবল দোকানের জোনের এলাকায় ([[OnlineOrders::place()]])।
 * ⓘ বন্ধ (ডিফল্ট) = আগের মতো; ⛔ মাইগ্রেশন কোনো দোকানে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'zones_only')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('zones_only')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'zones_only')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('zones_only');
            });
        }
    }
};
