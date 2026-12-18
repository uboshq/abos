<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৬ — ওয়ারেন্টির সিল (স্টিকার) নম্বর: দেওয়ার আগে লাগানো, কার্ডে ছাপা; ওয়ারেন্টিতে ফেরত এলে
 *   সিল ভাঙা কিনা দেখা — ভাঙা হলে দোকানের ওয়ারেন্টি নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'seal_no')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->string('seal_no', 30)->nullable();
                $t->boolean('seal_broken')->nullable();
                $t->index(['company_id', 'seal_no'], 'svc_job_seal');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'seal_no')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->dropIndex('svc_job_seal');
                $t->dropColumn(['seal_no', 'seal_broken']);
            });
        }
    }
};
