<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৯৫ — আটকের শেষ দিন (Salesforce Field Service-এর "on hold until"): গ্রাহক বললেন "সোমবার জানাব" —
 *   সেদিন কাজ নিজে ছাড়া পায় আর টেকনিশিয়ান খবর পান; কেউ মনে রাখার দরকার নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'hold_until')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->date('hold_until')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'hold_until')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('hold_until'));
        }
    }
};
