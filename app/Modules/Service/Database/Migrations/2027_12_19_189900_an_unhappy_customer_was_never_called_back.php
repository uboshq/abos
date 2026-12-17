<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৯৯ (১৯ ডিসেম্বর ২০২৬) — কম নম্বর দেওয়া গ্রাহককে কে, কবে ফোন করল, কী হলো ([[CsatFollowUp]])।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'csat_followed_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->timestamp('csat_followed_at')->nullable();
            $table->unsignedBigInteger('csat_followed_by')->nullable();
            $table->string('csat_follow_note', 300)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'csat_followed_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn(['csat_followed_at', 'csat_followed_by', 'csat_follow_note']);
        });
    }
};
