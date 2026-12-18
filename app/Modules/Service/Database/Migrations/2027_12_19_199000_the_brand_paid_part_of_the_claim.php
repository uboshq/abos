<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৯৬ — ব্র্যান্ডের কাছে ওয়ারেন্টি দাবির টাকা মেলানো: কত এল (`claim_received`, আংশিকও) আর কবে দাবি খোলা
 *   (`claim_opened_on`, বয়স গোনার জন্য)। দাবির পাতায় দাবি/এল/বাকি আর বয়স ধরে বাকি।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'claim_received')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->decimal('claim_received', 18, 4)->nullable();
            $table->date('claim_opened_on')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'claim_received')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn(['claim_received', 'claim_opened_on']);
        });
    }
};
