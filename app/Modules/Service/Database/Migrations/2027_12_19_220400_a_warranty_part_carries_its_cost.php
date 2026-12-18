<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৪ (abos-64) — ওয়ারেন্টি/চুক্তির কাজে মজুদ থেকে যাওয়া যন্ত্রাংশের খরচ (মজুদের খরচ-স্তর থেকে),
 *   কাজের লাভে যোগ হয় — বিল নেই বলে আগে এ খরচ কোথাও দেখা যেত না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'parts_issue_cost')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->decimal('parts_issue_cost', 18, 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'parts_issue_cost')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('parts_issue_cost'));
        }
    }
};
