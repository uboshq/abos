<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৬৯ — দোকানপিছু সুইচ: ক্রেতাকে অর্ডার নেওয়া/পাঠানো/পৌঁছানোর SMS ([[OrderTexts]])। ডিফল্ট বন্ধ। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'order_sms')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('order_sms')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'order_sms')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('order_sms');
            });
        }
    }
};
