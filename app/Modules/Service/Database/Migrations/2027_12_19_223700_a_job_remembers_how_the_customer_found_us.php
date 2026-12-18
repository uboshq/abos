<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৭ (১৯ ডিসেম্বর ২০২৬) — গ্রাহক আমাদের কোথা থেকে চিনলেন (RepairShopr/RepairDesk "referral source"):
 *   জমার সময় বাছা, রিপোর্টে উৎস ধরে কাজ আর আয় ([[ServiceReports::heardFrom()]])। ⓘ টেবিল [[JobCard]]-এর `$table` = svc_job_cards।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'heard_from')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->string('heard_from', 20)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'heard_from')) {
            Schema::table('svc_job_cards', fn (Blueprint $table) => $table->dropColumn('heard_from'));
        }
    }
};
