<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⛔ CSAT-এর ডিফল্ট বন্ধ (মালিকের পক্ষে CO, ১৮ ডিসেম্বর ২০২৬): মালিক নিজে চালু না করা পর্যন্ত কোনো গ্রাহকের কাছে নিজে থেকে SMS নয়।
 * ⓘ আগে যে কোম্পানি নিজে নিয়ম রেখেছে তার পছন্দ অটুট — কেবল নতুন সারির ডিফল্ট বদলায় ([[Surveys::settings()]]-এর একই কথা)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crm_survey_settings', 'csat_enabled')) {
            Schema::table('crm_survey_settings', function (Blueprint $table) {
                $table->boolean('csat_enabled')->default(false)->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('crm_survey_settings', function (Blueprint $table) {
            $table->boolean('csat_enabled')->default(true)->change();
        });
    }
};
