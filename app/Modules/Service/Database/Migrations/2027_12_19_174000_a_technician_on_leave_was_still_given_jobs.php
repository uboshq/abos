<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৬০ (১৯ ডিসেম্বর ২০২৬) — টেকনিশিয়ান কোন তারিখ পর্যন্ত ছুটিতে ([[Technician::onLeave()]])।
 *   ⛔ আগে ছুটির মানুষও কাজ দেওয়ার তালিকায় থাকতেন — কাজ পড়ে থাকত, SLA পেরোত।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_technicians', 'off_until')) {
            return;
        }
        Schema::table('svc_technicians', function (Blueprint $table) {
            $table->date('off_until')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_technicians', 'off_until')) {
            return;
        }
        Schema::table('svc_technicians', function (Blueprint $table) {
            $table->dropColumn('off_until');
        });
    }
};
