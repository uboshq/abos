<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১১০ — রোগনির্ণয়ের চেকলিস্ট: যন্ত্রের ধরন ধরে প্রতিটা পরীক্ষার ফল (ঠিক/ত্রুটি/পরীক্ষা হয়নি),
 *   কোটেশন রাখার সময় টিক দেওয়া, রিপোর্টে ছাপা। পরীক্ষার নাম => ফল।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'diag_checks')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->json('diag_checks')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'diag_checks')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('diag_checks'));
        }
    }
};
