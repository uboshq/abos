<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৬৪ — বসানো যন্ত্র বাতিল (FSM-এর "decommission"): কবে, কেন — খাতায় থাকে, সার্ভিসের খবর আর আসে না। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'retired_on')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->date('retired_on')->nullable();
                $t->string('retire_reason', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn(['retired_on', 'retire_reason']);
        });
    }
};
