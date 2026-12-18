<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১০০ — জমার সময় তোলা যন্ত্রের ছবি (কাগজের নম্বর দিয়ে চেনা, নাম দিয়ে নয়)।
 *   ⓘ সেটিং চালু থাকলে জমায় অন্তত একটা ছবি বাধ্যতামূলক; হাতে দেওয়ার সময় পাশে দেখায়, দাগ-ফাটল মিলিয়ে নিতে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'intake_photo_ids')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->json('intake_photo_ids')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'intake_photo_ids')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('intake_photo_ids');
        });
    }
};
