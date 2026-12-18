<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১১৯ (১৯ ডিসেম্বর ২০২৬) — চুক্তি ছাড়া রক্ষণাবেক্ষণের মনে করানো: হাতে দেওয়ার কয়েক মাস পরে একবার SMS।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards — [[JobCard]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'maintenance_reminded_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->timestamp('maintenance_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'maintenance_reminded_at')) {
            Schema::table('svc_job_cards', fn (Blueprint $table) => $table->dropColumn('maintenance_reminded_at'));
        }
    }
};
