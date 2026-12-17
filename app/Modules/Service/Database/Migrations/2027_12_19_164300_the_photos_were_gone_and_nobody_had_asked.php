<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৪৩ (১৯ ডিসেম্বর ২০২৬) — জমার সময় ডেটার কথা: গ্রাহক ব্যাকআপ নিয়েছেন, নাকি ডেটা মুছে যেতে পারে মেনে নিলেন।
 *   ⛔ আগে মেরামতে ছবি-নম্বর মুছে গেলে দোকানের কাছে কোনো লেখা থাকত না।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'data_backup')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->string('data_backup', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'data_backup')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->dropColumn('data_backup');
            });
        }
    }
};
