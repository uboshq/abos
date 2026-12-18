<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৭০ — মেরামতের কিছুদিন পরে "একবার দেখিয়ে নিন" SMS (ServiceM8/mHelpDesk-এর recurring reminder) — প্রতি কাজে একবারই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'followup_sent_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->timestamp('followup_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'followup_sent_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('followup_sent_at');
        });
    }
};
