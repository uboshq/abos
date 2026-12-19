<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৬৬ — জোনের চার্জের ধাপ ওজন ধরেও: basis = goods (মালের অঙ্ক) | weight (গ্রাম); goods_from-ই ধাপের শুরু।
 * ⓘ একই জোনে একই ভিত্তিতে একই শুরু একবার — পুরনো চাবি (zone, goods_from) বদলে (zone, basis, goods_from)। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commerce_zone_rates') && ! Schema::hasColumn('commerce_zone_rates', 'basis')) {
            Schema::table('commerce_zone_rates', function (Blueprint $table) {
                $table->string('basis', 8)->default('goods');
            });
            Schema::table('commerce_zone_rates', function (Blueprint $table) {
                $table->unique(['zone_id', 'basis', 'goods_from'], 'cmzr_basis_uq');
            });
            Schema::table('commerce_zone_rates', function (Blueprint $table) {
                $table->dropUnique('cmzr_one_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_zone_rates', 'basis')) {
            Schema::table('commerce_zone_rates', function (Blueprint $table) {
                $table->unique(['zone_id', 'goods_from'], 'cmzr_one_uq');
            });
            Schema::table('commerce_zone_rates', function (Blueprint $table) {
                $table->dropUnique('cmzr_basis_uq');
                $table->dropColumn('basis');
            });
        }
    }
};
