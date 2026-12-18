<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১২১ (১৯ ডিসেম্বর ২০২৬) — গ্রাহক "না" বলা কাজ মনে রাখা (Shopmonkey/Tekmetric "declined work"):
 *   কয়েক দিন পরে একবার SMS, আর এক ক্লিকে নতুন এস্টিমেট। "না"-র সারিগুলো প্রস্তাবের সংস্করণে আগেই আছে (ফাঁক ১১৩)।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards — [[JobCard]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $table) {
            if (! Schema::hasColumn('svc_job_cards', 'declined_reminded_at')) {
                $table->timestamp('declined_reminded_at')->nullable();
            }
            if (! Schema::hasColumn('svc_job_cards', 'declined_estimate_id')) {
                $table->unsignedBigInteger('declined_estimate_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['declined_reminded_at', 'declined_estimate_id'] as $col) {
            if (Schema::hasColumn('svc_job_cards', $col)) {
                Schema::table('svc_job_cards', fn (Blueprint $table) => $table->dropColumn($col));
            }
        }
    }
};
