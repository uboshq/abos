<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — ব্যাকবারের মাল আলাদা গুদামে (মালিকের চূড়ান্ত পরিকল্পনা §13-66; CO ১৯ ডিসেম্বর ২০২৬):
 *   শাখার "ব্যাকবারের গুদাম" — দেওয়া থাকলে সেবায় খরচের মাল ওখান থেকে কাটে, খুচরা তাক ছোঁয় না; না দিলে আগের মতো শাখার প্রধান গুদাম।
 * ⓘ FK নয় — Inventory-র গুদাম মোছা হয় নরমভাবে (deleted_at), আর মোছা গুদাম দোকান নিজেই ফেলে দেয় ([[BeautyBackbarStore]])।
 * ⛔ প্রতিটা ধাপ আলাদা পাহারায় (MySQL-এ DDL ফেরে না)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_branch_profiles') && ! Schema::hasColumn('bw_branch_profiles', 'backbar_warehouse_id')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t) {
                $t->unsignedBigInteger('backbar_warehouse_id')->nullable();
            });
        }
        if (Schema::hasTable('bw_branch_profiles') && ! Schema::hasIndex('bw_branch_profiles', 'bwbp_backbar_wh_ix')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t) {
                $t->index('backbar_warehouse_id', 'bwbp_backbar_wh_ix');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('bw_branch_profiles', 'bwbp_backbar_wh_ix')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t) {
                $t->dropIndex('bwbp_backbar_wh_ix');
            });
        }
        if (Schema::hasColumn('bw_branch_profiles', 'backbar_warehouse_id')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t) {
                $t->dropColumn('backbar_warehouse_id');
            });
        }
    }
};
