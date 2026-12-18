<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৩ (১৯ ডিসেম্বর ২০২৬) — কাজ থেকেই যন্ত্রাংশের বিশেষ অর্ডার (RepairDesk "special order"):
 *   কাজের ঘাটতির ক্রয়-চাহিদা কোনটা, আর মাল এসে কাজ কবে নিজে চালু হলো ([[JobParts::specialOrder()]])।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'special_order_id')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->unsignedBigInteger('special_order_id')->nullable()->index();
            $table->timestamp('special_order_arrived_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'special_order_id')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn(['special_order_id', 'special_order_arrived_at']);
        });
    }
};
