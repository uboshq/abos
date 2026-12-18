<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৯৩ — কথার দিন পেরোলে গ্রাহককে নিজে থেকে জানানো (ServiceTitan/RepairShopr-এর "delay notification"):
 *   কবে জানানো হলো — একই কথার দিনে একবারই; নতুন দিন দিলে আবার পেরোলে আবার।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'late_noticed_at')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->timestamp('late_noticed_at')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'late_noticed_at')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('late_noticed_at'));
        }
    }
};
