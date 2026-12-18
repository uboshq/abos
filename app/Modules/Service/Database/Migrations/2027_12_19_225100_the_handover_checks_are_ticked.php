<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৭০ — হাতে দেওয়ার আগে বাধ্যতামূলক যাচাই (সেটিং `service.handover.checks`, প্রতি লাইনে একটা);
 *   কাউন্টারে সবগুলো টিক না পড়লে যন্ত্র হাতে যায় না; টিক দেওয়া তালিকা কাজে লেখা থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'handover_checks')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->json('handover_checks')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'handover_checks')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('handover_checks'));
        }
    }
};
