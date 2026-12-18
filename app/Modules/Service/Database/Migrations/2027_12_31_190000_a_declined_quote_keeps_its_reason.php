<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৬০ — গ্রাহক খরচে "না" বললে কেন (ServiceTitan-এর "unsold estimate reason"): দাম বেশি, সময় বেশি, সারানোর মানে নেই,
 *   নতুন কিনবেন, অন্য জায়গায়, অন্য — KPI পাতায় কারণ ধরে গোনা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'decline_code')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->string('decline_code', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t) {
            $t->dropColumn('decline_code');
        });
    }
};
