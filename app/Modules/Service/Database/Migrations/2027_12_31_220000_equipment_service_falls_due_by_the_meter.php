<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ২৬৩ — মিটার ধরে সার্ভিস বাকি (FSM-এর "usage-based maintenance"): যেমন প্রতি ২৫০ চলা ঘণ্টায় জেনারেটরের সার্ভিস। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'interval_reading')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->decimal('interval_reading', 14, 2)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('interval_reading');
        });
    }
};
