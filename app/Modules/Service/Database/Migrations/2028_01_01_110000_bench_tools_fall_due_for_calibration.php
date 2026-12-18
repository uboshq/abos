<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৬৬ — যন্ত্রপাতির ক্যালিব্রেশন (মাল্টিমিটার, ব্যাটারি টেস্টার — ISO/ব্র্যান্ড সার্ভিস সেন্টারের নিয়ম): কত মাস পরপর, পরেরটা কবে। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_tools', 'calibration_due')) {
            Schema::table('svc_tools', function (Blueprint $t) {
                $t->unsignedSmallInteger('calibration_months')->nullable();
                $t->date('calibration_due')->nullable();
                $t->date('calibrated_on')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_tools', function (Blueprint $t) {
            $t->dropColumn(['calibration_months', 'calibration_due', 'calibrated_on']);
        });
    }
};
