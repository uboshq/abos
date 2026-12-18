<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ Commerce-এর শেষ ঘাটতি (১৮ ডিসেম্বর ২০২৬) — প্রাতিষ্ঠানিক ক্রেতা চেকআউটে নিজের BIN (ভ্যাট নিবন্ধন নম্বর) দিতে পারতেন না;
 *   মূসক-৬.৩-এ ক্রেতার BIN লাগে। এখন দোকানের সুইচ `ask_bin` (ডিফল্ট বন্ধ), আর অর্ডারে `buyer_bin` ([[BuyerBin]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'ask_bin')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('ask_bin')->default(false);
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'buyer_bin')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->string('buyer_bin', 13)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'buyer_bin')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropColumn('buyer_bin');
            });
        }

        if (Schema::hasColumn('commerce_storefronts', 'ask_bin')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('ask_bin');
            });
        }
    }
};
