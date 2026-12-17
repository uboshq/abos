<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১২ (১৯ ডিসেম্বর ২০২৬) — কাজের ধাপের টীকা গ্রাহকের পাতায় দেখানো যায় কিনা
 *   (RepairDesk-এর customer portal "public notes")। ⛔ আগে গ্রাহক কেবল অবস্থার একটা শব্দ দেখতেন — কেন দেরি, কী পাওয়া গেল, কিছুই না।
 * ⓘ ডিফল্ট না: ভেতরের টীকা ভেতরেই থাকে, যতক্ষণ না কর্মী নিজে "গ্রাহককে দেখাও" বাছেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_events', 'for_customer')) {
            return; // ⓘ আবার চালালে ভাঙে না
        }
        Schema::table('svc_job_events', function (Blueprint $table) {
            $table->boolean('for_customer')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_events', 'for_customer')) {
            return;
        }
        Schema::table('svc_job_events', function (Blueprint $table) {
            $table->dropColumn('for_customer');
        });
    }
};
