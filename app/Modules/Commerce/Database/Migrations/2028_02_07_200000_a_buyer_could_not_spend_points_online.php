<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৭১ — চেকআউটে কত পয়েন্ট খরচ আর তার টাকা ([[OrderPoints]]); টাকাটা আদেশের সারির ছাড়ে, এখানে কেবল দেখানোর জন্য। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('commerce_orders', 'points_used')) {
                $table->decimal('points_used', 18, 4)->default(0);
            }
            if (! Schema::hasColumn('commerce_orders', 'points_discount')) {
                $table->decimal('points_discount', 18, 4)->default(0);
            }
        });
    }

    public function down(): void
    {
        foreach (['points_used', 'points_discount'] as $column) {
            if (Schema::hasColumn('commerce_orders', $column)) {
                Schema::table('commerce_orders', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
