<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩১ (১৯ ডিসেম্বর ২০২৬) — হাতে দেওয়ার সময় জমার জিনিস (চার্জার, কভার…) কী কী ফেরত গেল।
 *   ⛔ আগে জমার সময় লেখা হতো, ফেরতের সময় কেউ মেলাত না — গ্রাহক পরে "চার্জার দেননি" বললে প্রমাণ থাকত না।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'accessories_returned')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->json('accessories_returned')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'accessories_returned')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->dropColumn('accessories_returned');
            });
        }
    }
};
