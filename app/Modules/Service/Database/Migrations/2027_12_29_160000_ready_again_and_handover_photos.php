<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৯৮, ১৯৯ — "প্রস্তুত" খবর আবার পাঠানোর সময় (বারবার নয়), আর হাতে দেওয়ার মুহূর্তের ছবি
 *   (যন্ত্র কী অবস্থায় গেল — পরে "দাগ দোকানে লেগেছে" দাবির উত্তর)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (! Schema::hasColumn('svc_job_cards', 'ready_resent_at')) {
                $t->dateTime('ready_resent_at')->nullable();
            }
            if (! Schema::hasColumn('svc_job_cards', 'handover_photo_ids')) {
                $t->json('handover_photo_ids')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            foreach (['ready_resent_at', 'handover_photo_ids'] as $c) {
                if (Schema::hasColumn('svc_job_cards', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
