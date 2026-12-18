<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৪ — আমাদের মেরামতের পরে ফেরত আসা কাজের কারণ (RepairDesk-এর warranty-claim reason; [[JobCard::COMEBACK_REASONS]])।
 *   ⓘ কাজের মান, একই যন্ত্রাংশ আবার, নতুন সমস্যা, গ্রাহকের হাতে নষ্ট, প্রথমবার সারেনি — রিপোর্টে কারণ আর আগের টেকনিশিয়ান ধরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'comeback_reason')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->string('comeback_reason', 30)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'comeback_reason')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('comeback_reason');
        });
    }
};
