<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৮ — ব্যাটারির স্বাস্থ্য (%) আর চার্জ-চক্র, জমায় আর দেওয়ার আগে — রিপোর্টে আগে/পরে
 *   (RepairDesk / Phonecheck-এর "device health")। ব্যাটারি বদলের প্রমাণ, আর "আপনারা ব্যাটারি নষ্ট করেছেন" তর্কের উত্তর।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'battery_in')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->unsignedTinyInteger('battery_in')->nullable();
                $t->unsignedSmallInteger('cycles_in')->nullable();
                $t->unsignedTinyInteger('battery_out')->nullable();
                $t->unsignedSmallInteger('cycles_out')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'battery_in')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn(['battery_in', 'cycles_in', 'battery_out', 'cycles_out']));
        }
    }
};
