<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৫৪ (১৯ ডিসেম্বর ২০২৬) — কাজ ধরে গ্রাহকের SMS-এর ভাষা (bn / en; null = অ্যাপের ভাষা)।
 *   ⛔ আগে সব SMS কাউন্টারের মানুষের পর্দার ভাষায় যেত — বিদেশি গ্রাহক বাংলা, বা গ্রামের গ্রাহক ইংরেজি পেতেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'sms_locale')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->string('sms_locale', 2)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'sms_locale')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('sms_locale');
        });
    }
};
