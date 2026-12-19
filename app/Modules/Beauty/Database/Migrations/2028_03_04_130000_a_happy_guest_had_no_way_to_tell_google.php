<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ শাখার গুগল রিভিউর লিংক (পরিকল্পনা ৭৫; ১৯ ডিসেম্বর ২০২৬) — মতামত দেওয়ার পরে অতিথি গুগলেও লিখতে পারেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_branch_profiles') && ! Schema::hasColumn('bw_branch_profiles', 'google_review_url')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t): void {
                $t->string('google_review_url', 300)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bw_branch_profiles') && Schema::hasColumn('bw_branch_profiles', 'google_review_url')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t): void {
                $t->dropColumn('google_review_url');
            });
        }
    }
};
