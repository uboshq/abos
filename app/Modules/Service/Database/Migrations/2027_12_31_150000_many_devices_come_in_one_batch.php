<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৪০ — এক গ্রাহকের অনেক যন্ত্র একসাথে (RepairShopr / Zoho FSM-এর "batch intake"): অফিস ১০টা ল্যাপটপ দিলে
 *   প্রতিটা আলাদা কাজ, কিন্তু একই দলের নম্বর (প্রথম কাজের নম্বর) — একসাথে খোঁজা, কাজের পাতায় দলের বাকি কাজ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'batch_ref')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->string('batch_ref', 40)->nullable();
                $t->index(['company_id', 'batch_ref'], 'svc_job_batch_ref');
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t) {
            $t->dropIndex('svc_job_batch_ref');
            $t->dropColumn('batch_ref');
        });
    }
};
