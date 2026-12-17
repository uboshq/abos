<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৮ (১৯ ডিসেম্বর ২০২৬) — টেকনিশিয়ানের চাওয়া যন্ত্রাংশ ডেস্কের চাহিদার পাতায়, আর "দেওয়া হলো" চিহ্ন।
 *   ⛔ আগে চাওয়াটা কেবল কাজের ইতিহাসে লেখা আর একটা বিজ্ঞপ্তি — কোনটা দেওয়া হয়েছে কেউ জানত না।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_events)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_events', 'part_ask')) {
            return; // ⓘ আবার চালালে ভাঙে না
        }
        Schema::table('svc_job_events', function (Blueprint $table) {
            $table->string('part_ask', 120)->nullable();
            $table->unsignedSmallInteger('part_qty')->nullable();
            $table->timestamp('part_done_at')->nullable();
            $table->unsignedBigInteger('part_done_by')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_events', 'part_ask')) {
            return;
        }
        Schema::table('svc_job_events', function (Blueprint $table) {
            $table->dropColumn(['part_ask', 'part_qty', 'part_done_at', 'part_done_by']);
        });
    }
};
