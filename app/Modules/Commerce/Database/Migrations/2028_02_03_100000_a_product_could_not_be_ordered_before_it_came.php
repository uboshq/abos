<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৬৫ — দোকানের পণ্যে প্রি-অর্ডার (আসার আগেই, মজুদ থাকুক না থাকুক) আর ব্যাক-অর্ডার (শেষ হলেও অর্ডার নেওয়া)।
 * ⓘ advance_mode খালি = সাধারণ (মজুদ ধরে); available_on = কবে থেকে পাঠানো যাবে (ক্রেতাকে দেখানো, অর্ডারে expected_on)।
 * ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefront_products', 'advance_mode')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->string('advance_mode', 10)->nullable();
                $table->date('available_on')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefront_products', 'advance_mode')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->dropColumn(['advance_mode', 'available_on']);
            });
        }
    }
};
