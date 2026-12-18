<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E9 (6 Jan 2028) — দোকানের পণ্যে অর্ডারপ্রতি সর্বনিম্ন আর সর্বোচ্চ পরিমাণ ছিল না ([[OrderLimits]])।
 * ⓘ দুটোই খালি = আগের মতো সীমা নেই; সর্বোচ্চ খালি রাখা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefront_products', 'min_qty')) {
            Schema::table('commerce_storefront_products', function (Blueprint $table) {
                $table->decimal('min_qty', 18, 4)->nullable();
                $table->decimal('max_qty', 18, 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_storefront_products', function (Blueprint $table) {
            $table->dropColumn(['min_qty', 'max_qty']);
        });
    }
};
