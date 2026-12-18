<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৮ — আটকে থাকা বা যন্ত্রাংশের অপেক্ষায় পড়ে থাকা কাজের ধরা মাল X দিন পর তাকে ফেরে
 *   (ServiceTitan / SAP-এর "reservation expiry"); কাজ আবার চললে আবার ধরা হয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'parts_released_at')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->timestamp('parts_released_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'parts_released_at')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('parts_released_at'));
        }
    }
};
