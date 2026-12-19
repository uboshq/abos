<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — শাখার ট্যাবলেটে নিজে চেক-ইন (কিয়স্ক; abos-64): অতিথি কেবল "এসেছি" বলতে ডেস্কে লাইনে দাঁড়াতেন।
 * ⓘ শাখার কিয়স্ক-চাবি — কেবল sha256 থাকে (চাবি নিজে নয়); নতুন চাবি দিলে পুরোনো ট্যাবলেট আর খোলে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_branch_profiles', 'kiosk_token_hash')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t): void {
                $t->string('kiosk_token_hash', 64)->nullable();
            });
        }
        if (! Schema::hasIndex('bw_branch_profiles', 'bwbp_kiosk_once')) {
            Schema::table('bw_branch_profiles', function (Blueprint $t): void {
                $t->unique('kiosk_token_hash', 'bwbp_kiosk_once');
            });
        }
    }

    public function down(): void
    {
        Schema::table('bw_branch_profiles', function (Blueprint $t): void {
            if (Schema::hasColumn('bw_branch_profiles', 'kiosk_token_hash')) {
                $t->dropUnique('bwbp_kiosk_once');
                $t->dropColumn('kiosk_token_hash');
            }
        });
    }
};
