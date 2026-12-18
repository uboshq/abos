<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6 মাল্টি-কারেন্সি (30 Dec 2026) — দেখানোর মুদ্রা ([[ShopCurrencies]]):
 *    ক্রেতা দাম নিজের মুদ্রায় আন্দাজে দেখেন (মাস্টার ডেটার হারে); অর্ডার, বিল আর টাকা দোকানের মুদ্রায় (টাকা)।
 *    অর্ডারে কোন মুদ্রা আর কোন হারে দেখেছিলেন তা লেখা থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'show_currencies')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->json('show_currencies')->nullable()->after('currency');
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'shown_currency')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->char('shown_currency', 3)->nullable()->after('source');
                $table->decimal('shown_rate', 18, 6)->nullable()->after('shown_currency');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropColumn(['shown_currency', 'shown_rate']);
        });

        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropColumn('show_currencies');
        });
    }
};
