<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৮৮ — কাজের ঘড়ি থামানোর কারণ (ServiceTitan-এর "pause reason", Salesforce Field Service-এর "on hold reason"):
 *   বিরতি, যন্ত্রাংশের অপেক্ষা, গ্রাহকের ফোন, অন্য কাজ, দিনের শেষ — কোথায় সময় যায় দেখা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_work_sessions', 'stop_reason')) {
            Schema::table('svc_work_sessions', fn (Blueprint $t) => $t->string('stop_reason', 20)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_work_sessions', 'stop_reason')) {
            Schema::table('svc_work_sessions', fn (Blueprint $t) => $t->dropColumn('stop_reason'));
        }
    }
};
