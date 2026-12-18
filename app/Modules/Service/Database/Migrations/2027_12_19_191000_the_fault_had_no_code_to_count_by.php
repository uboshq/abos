<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৮০ — রোগনির্ণয়ে ত্রুটির কোড ([[JobCard::faultCodes()]]; RepairShopr/ServiceM8-এর problem codes)।
 *   ⓘ কোডের তালিকা কোম্পানির সেটিংয়ে; রিপোর্টে কোড ধরে কাজের সংখ্যা, গড় সময় আর আয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'fault_code')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->string('fault_code', 20)->nullable()->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'fault_code')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropIndex(['fault_code']);
            $table->dropColumn('fault_code');
        });
    }
};
