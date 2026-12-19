<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৬৭ — দোকানপিছু সুইচ: ফিডে (XML আর CSV) কেবল মজুদে থাকা পণ্য ([[ProductFeed::rows()]])। ডিফল্ট বন্ধ। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'feed_in_stock_only')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('feed_in_stock_only')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'feed_in_stock_only')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('feed_in_stock_only');
            });
        }
    }
};
