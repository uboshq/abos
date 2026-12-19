<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কমার্স গ্যাপ ৬৬ — পণ্যের ওজন (গ্রাম), ডেলিভারির ওজনের ধাপের জন্য; খালি = জানা নেই। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inv_products', 'weight_grams')) {
            Schema::table('inv_products', function (Blueprint $table) {
                $table->unsignedInteger('weight_grams')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('inv_products', 'weight_grams')) {
            Schema::table('inv_products', function (Blueprint $table) {
                $table->dropColumn('weight_grams');
            });
        }
    }
};
