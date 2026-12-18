<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১০১ (১৯ ডিসেম্বর ২০২৬) — হাতে দেওয়ার সময় গ্রাহকের সই আর নাম (RepairDesk / ServiceTitan "pickup signature"):
 *   "যন্ত্র ঠিকঠাক বুঝে পেলাম" — পরে "পাইনি" বা "অন্য দাগ" বললে প্রমাণ। ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'handover_signature')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->longText('handover_signature')->nullable();
            $table->string('handover_signer', 120)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'handover_signature')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn(['handover_signature', 'handover_signer']);
        });
    }
};
