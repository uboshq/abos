<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৭ (১৯ ডিসেম্বর ২০২৬) — কোটেশন পাঠানোর পর গ্রাহক চুপ থাকলে একবার মনে করানো; কবে গেল মনে রাখা।
 *   ⛔ আগে যন্ত্র "সম্মতির অপেক্ষা"-য় দিনের পর দিন পড়ে থাকত — কেউ আবার জিজ্ঞেস না করলে।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->timestamp('consent_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('consent_reminded_at');
        });
    }
};
