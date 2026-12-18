<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৪ — একই যন্ত্রের দুটো টিকিট একটায় (RepairShopr-এর "merge tickets"): বাড়তিটা বাতিল, কোনটায় গেল তা লেখা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'merged_into_id')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->foreignId('merged_into_id')->nullable()->constrained('svc_job_cards')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'merged_into_id')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->dropConstrainedForeignId('merged_into_id');
            });
        }
    }
};
